<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Application\Comercial\PlantillaDeCarta;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Carta\Producto;
use Pos\Infrastructure\Hojas\EscritorDeExcel;
use Pos\Infrastructure\Hojas\LectorDeExcel;
use Tests\Acceso\Entrada;
use Tests\Carta\CartaDePrueba;
use Tests\Comercial\Servidor\ComercialDePrueba as Comercial;

conDosEmpresas();

beforeEach(function () {
    Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $this->carta = CartaDePrueba::crear($this->a);
    $this->contar = fn (string $tabla) => Tenancy::ejecutarComo($this->a->id, fn () => DB::table($tabla)->count());
});

function libro(array $platos, array $opciones = []): string
{
    return base64_encode(EscritorDeExcel::crear([
        'Platos' => ['anchos' => [], 'filas' => [PlantillaDeCarta::COLUMNAS_DE_PLATOS, ...$platos]],
        'Opciones' => ['anchos' => [], 'filas' => [PlantillaDeCarta::COLUMNAS_DE_OPCIONES, ...$opciones]],
    ]));
}

it('la plantilla se descarga y se puede leer', function () {
    $plantilla = Comercial::pedir('GET', 'carta/importacion/plantilla')->assertOk()->assertJson(['nombre' => 'plantilla-carta.xlsx'])->json('contenido_base64');
    $hojas = LectorDeExcel::leer(base64_decode($plantilla));
    expect(array_keys($hojas))->toBe(['Platos', 'Opciones', 'Cómo llenarla'])->and(array_values($hojas['Platos'][1]))->toBe(PlantillaDeCarta::COLUMNAS_DE_PLATOS);
});

it('guarda platos, variantes, categorías, precios y opciones', function () {
    $archivo = libro([
        ['Bebidas', 'Jarra', 'Chicha', null, 18, null, null, 'Bebida', null],
        ['Bebidas', 'Chicha', null, 'De la casa', '7,50', null, null, 'bebida', 'Tamaño; término'],
        ['fondos', 'Ají de gallina', null, null, 'S/ 28.90', 'Exonerado', 'parrilla', 'Fondo', null],
    ], [['Tamaño', 1, 1, 'Chico', null], ['Tamaño', null, null, 'Grande', 2.5]]);
    Comercial::pedir('POST', 'carta/importacion/revision', ['archivo' => $archivo])->assertOk()->assertExactJson(['platos' => 3, 'categorias' => 1, 'grupos' => 1, 'errores' => []]);
    expect(($this->contar)('producto'))->toBe(1);
    Comercial::pedir('POST', 'carta/importacion', ['archivo' => $archivo])->assertCreated()->assertExactJson(['platos' => 3, 'categorias' => 1, 'grupos' => 1]);

    $platos = Tenancy::ejecutarComo($this->a->id, fn () => Producto::query()->get()->keyBy('nombre'));
    expect($platos['Jarra']->variante_de_id)->toBe($platos['Chicha']->id)
        ->and($platos['Ají de gallina'])->afectacion_igv->toBe('20')->categoria_id->toBe($this->carta['categoriaId'])->area_preparacion_id->toBe($this->carta['areaId']);
    Comercial::pedir('GET', "productos/{$platos['Chicha']->id}")->assertJsonPath('precios.0.precio_cent', 750)->assertJsonPath('grupos.*.nombre', ['Tamaño', 'Término']);
    expect(Comercial::bitacora($this->a))->toContain('carta.importar');
    Comercial::pedir('POST', 'carta/importacion/revision', ['archivo' => $archivo])->assertJsonCount(5, 'errores');
});

it('dice en qué fila está cada error y no guarda nada', function () {
    $archivo = libro([
        ['Fondos', 'Lomo saltado', null, null, 30, null, null, null, null],
        [null, 'Sin categoría', null, null, 'gratis', null, null, null, null],
        ['Fondos', 'Tacu tacu', 'No existe', null, 10.555, 'Otro', 'Horno', 'Cena', 'Salsas'],
        ['Fondos', 'tacu  tacu', null, null, 12, null, null, null, null],
    ], [['Término', 1, 1, 'Azul', null], ['Extras', 3, 1, 'Huevo', 2]]);
    $errores = Comercial::pedir('POST', 'carta/importacion/revision', ['archivo' => $archivo])->assertOk()->json('errores');
    expect(array_map(fn (array $error) => "{$error['hoja']} {$error['fila']} {$error['columna']}", $errores))->toEqualCanonicalizing([
        'Opciones 2 Grupo', 'Opciones 3 Máximo', 'Opciones 3 Opción', 'Platos 2 Plato', 'Platos 3 Categoría', 'Platos 3 Precio',
        'Platos 4 Variante de', 'Platos 4 Precio', 'Platos 4 IGV', 'Platos 4 Área', 'Platos 4 Tanda', 'Platos 4 Opciones', 'Platos 5 Plato',
    ]);
    $antes = array_map($this->contar, ['producto', 'categoria', 'precio', 'modificador_grupo']);
    Comercial::pedir('POST', 'carta/importacion', ['archivo' => $archivo])->assertConflict()->assertJsonPath('codigo', 'carta_con_errores');
    expect(array_map($this->contar, ['producto', 'categoria', 'precio', 'modificador_grupo']))->toBe($antes);
});

it('explica un archivo que no sirve', function (string $contenido) {
    Comercial::pedir('POST', 'carta/importacion/revision', ['archivo' => base64_encode($contenido)])->assertOk()->assertJsonCount(1, 'errores')->assertJsonPath('platos', 0);
})->with([
    'texto' => ['nombre,precio'],
    'vacío' => [fn () => base64_decode(libro([]))],
    'zip sin hojas' => [fn () => (function () {
        $zip = new ZipArchive;
        $zip->open($ruta = tempnam(sys_get_temp_dir(), 'z'), ZipArchive::OVERWRITE);
        $zip->addFromString('x.txt', 'x');
        $zip->close();

        return file_get_contents($ruta);
    })()],
]);

it('importa una carta grande en un tiempo razonable', function () {
    $archivo = libro(array_map(fn (int $n) => ['Categoría '.($n % 20), "Plato $n", null, null, 10 + $n, null, 'Parrilla', 'Fondo', 'Término'], range(1, 1000)));
    $inicio = hrtime(true);
    Comercial::pedir('POST', 'carta/importacion', ['archivo' => $archivo])->assertCreated()->assertJson(['platos' => 1000, 'categorias' => 20]);
    expect((hrtime(true) - $inicio) / 1e9)->toBeLessThan(60);
});
