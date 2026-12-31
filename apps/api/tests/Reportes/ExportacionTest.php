<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Pos\Api\Exportacion\Reporte;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Domain\Reportes\TipoDeDato;
use Pos\Infrastructure\Exportacion\Columna;
use Pos\Infrastructure\Exportacion\Documento;
use Pos\Infrastructure\Exportacion\DocumentoPdf;
use Pos\Infrastructure\Exportacion\Hoja;
use Pos\Infrastructure\Exportacion\Valores;
use Tests\Acceso\Entrada;
use Tests\Costeo\Servidor\Cocina;
use Tests\Costeo\Servidor\CostosDePrueba;
use Tests\Reportes\Cuenta;

conDosEmpresas();

beforeEach(function () {
    Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    Entrada::persona($this->a->id, 'Luis', RolDeFabrica::Administrador);
});

function exportar(array $datos, string $quien = 'Ana'): TestResponse
{
    return test()->withToken(Entrada::token($quien))->postJson('v1/exportaciones', $datos);
}

function partesDelLibro(string $contenido): array
{
    $ruta = tempnam(sys_get_temp_dir(), 'prueba-');
    file_put_contents($ruta, $contenido);
    $libro = new ZipArchive;
    expect($libro->open($ruta))->toBeTrue();
    $partes = [];
    for ($i = 0; $i < $libro->numFiles; $i++) {
        $nombre = $libro->getNameIndex($i);
        $partes[$nombre] = $libro->getFromIndex($i);
        expect(simplexml_load_string($partes[$nombre]))->not->toBeFalse();
    }
    $libro->close();
    unlink($ruta);

    return $partes;
}

function textoDelPdf(string $pdf): string
{
    preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $flujos);

    return mb_convert_encoding(implode("\n", array_map(gzuncompress(...), $flujos[1])), 'UTF-8', 'Windows-1252');
}

it('descarga las ventas en Excel con persona, fecha e importes que son números', function () {
    Tenancy::ejecutarComo($this->a->id, fn () => Cuenta::cobrada($this->a->localId, '2026-12-10', '2026-12-10 20:00+00')
        ->con(Cocina::plato('Brasa', Cocina::categoria('Fondos')), 'Brasa', 1, 2050, 215));
    $respuesta = exportar(['reporte' => 'ventas', 'formato' => 'excel', 'local_id' => $this->a->localId, 'desde' => '2026-12-10', 'hasta' => '2026-12-10'])->assertOk();
    $partes = partesDelLibro($respuesta->getContent());

    expect($respuesta->headers->get('Content-Disposition'))->toMatch('/filename="ventas-\d{4}-\d{2}-\d{2}\.xlsx"/')
        ->and($partes['docProps/core.xml'])->toContain('<dc:creator>Ana</dc:creator>')
        ->and($partes['xl/workbook.xml'])->toContain('Por plato')
        ->and($partes['xl/worksheets/sheet1.xml'])->toContain('Descargado por Ana el', 'Local: Centro', 'Día: 10/12/2026', '<v>20.5000000000</v>');
    $registro = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('auditoria')->where('accion', 'datos.exportar')->sole());
    expect($registro->objeto_id)->toBe('ventas')->and(json_decode($registro->detalle, true))->toMatchArray(['formato' => 'excel', 'desde' => '2026-12-10']);
});

it('un texto que parece fórmula se guarda como texto', function (string $nombre) {
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('proveedor')->insert(['tenant_id' => $this->a->id, 'razon_social' => $nombre]));
    $hoja = partesDelLibro(exportar(['reporte' => 'proveedores', 'formato' => 'excel'])->assertOk()->getContent())['xl/worksheets/sheet1.xml'];

    expect($hoja)->not->toContain('<f>')->and($hoja)->toContain(' s="4" t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars($nombre, ENT_XML1 | ENT_QUOTES));
})->with(['=HYPERLINK("http://x","y")', '+51 999', '-2+3', '@SUM(A1)', ' =1+1']);

it('descarga un PDF con persona, fecha y número de página', function () {
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('proveedor')->insert(['tenant_id' => $this->a->id, 'razon_social' => 'Avícola (Ñaña) S.A.C.']));
    $respuesta = exportar(['reporte' => 'proveedores', 'formato' => 'pdf'])->assertOk()->assertHeader('Content-Type', 'application/pdf');

    expect($respuesta->getContent())->toStartWith('%PDF-1.4')->toEndWith("%%EOF\n")
        ->and(textoDelPdf($respuesta->getContent()))->toContain('Descargado por Ana el', 'Página 1 de 1', 'Avícola \(Ñaña\) S.A.C.');
});

it('un PDF largo repite la cabecera en cada página', function () {
    $documento = new Documento('Prueba', 'Empresa', [], 'Ana', new DateTimeImmutable('2026-12-31'), [new Hoja('Lista', [new Columna('Nombre', 'n')], array_fill(0, 100, ['x']))]);
    $texto = textoDelPdf(DocumentoPdf::escribir($documento));

    expect(substr_count($texto, '(Nombre)'))->toBe(substr_count($texto, '(Página '))->toBeGreaterThan(2);
});

it('todos los reportes se pueden descargar', function (string $reporte) {
    CostosDePrueba::agregarA($this->a->con(usuarioId: Entrada::persona($this->a->id, 'Eva', RolDeFabrica::Dueno), productoId: Tenancy::ejecutarComo($this->a->id, fn () => Cocina::plato('Ají', Cocina::categoria('Entradas')))));

    foreach (['excel', 'pdf'] as $formato) {
        exportar(['reporte' => $reporte, 'formato' => $formato, 'local_id' => $this->a->localId])->assertOk();
    }
})->with(array_column(Reporte::cases(), 'value'));

it('recorre todas las páginas de una lista y respeta el filtro', function () {
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('proveedor')->insert(array_map(fn (int $i) => ['tenant_id' => $this->a->id, 'razon_social' => sprintf('Proveedor %03d', $i), 'activo' => $i > 10], range(1, 230))));
    $filas = fn (array $filtros) => substr_count(partesDelLibro(exportar(['reporte' => 'proveedores', 'formato' => 'excel', 'filtros' => $filtros])->getContent())['xl/worksheets/sheet1.xml'], 'Proveedor ');

    expect($filas([]))->toBe(230)->and($filas(['activo' => 'false']))->toBe(10);
});

it('avisa si hay demasiados registros en lugar de cortarlos', function () {
    config(['reportes.filas_por_pdf' => 1]);
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('proveedor')->insert([['tenant_id' => $this->a->id, 'razon_social' => 'Uno'], ['tenant_id' => $this->a->id, 'razon_social' => 'Dos']]));

    exportar(['reporte' => 'proveedores', 'formato' => 'pdf'])->assertUnprocessable()->assertJsonStructure(['campos' => ['formato']]);
    expect(Tenancy::ejecutarComo($this->a->id, fn () => DB::table('auditoria')->where('accion', 'datos.exportar')->count()))->toBe(0);
});

it('sin permiso no exporta, y nadie exporta otra empresa', function () {
    exportar(['reporte' => 'proveedores', 'formato' => 'excel'], 'Luis')->assertForbidden();
    exportar(['reporte' => 'ventas', 'formato' => 'excel', 'local_id' => $this->b->localId])->assertNotFound();
    exportar(['reporte' => 'clientes', 'formato' => 'excel'])->assertUnprocessable()->assertJsonStructure(['campos' => ['reporte']]);
});

it('escribe cada dato como en el panel', function (int|string $valor, TipoDeDato $tipo, string $escrito, ?string $enExcel) {
    expect([Valores::escrito($valor, $tipo), Valores::numeroDeExcel($valor, $tipo)])->toBe([$escrito, $enExcel]);
})->with([
    [-123456, TipoDeDato::Soles, '-S/ 1,234.56', '-1234.5600000000'],
    [1500, TipoDeDato::Milesimas, '1.5', '1.5000000000'],
    [1050, TipoDeDato::Porcentaje, '10.50%', '0.1050000000'],
    [5430, TipoDeDato::Horas, '1 h 30 min', '1.5083333333'],
    ['2026-12-31', TipoDeDato::Dia, '31/12/2026', '46387.0000000000'],
    ['2026-12-31T17:00:00Z', TipoDeDato::Momento, '31/12/2026 12:00', '46387.5000000000'],
    [7, TipoDeDato::HoraDelDia, '07:00', null],
]);
