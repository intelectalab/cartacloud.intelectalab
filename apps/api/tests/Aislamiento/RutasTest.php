<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Configuracion\Impresora;
use Tests\Acceso\Entrada;
use Tests\Aislamiento\EmpresaDePrueba;
use Tests\Aislamiento\Modelos\LocalDePrueba;
use Tests\Aislamiento\RecorridoDeRutas;
use Tests\Cadena\Servidor\CadenaDePrueba;
use Tests\Canales\Servidor\CanalesDePrueba;
use Tests\Carta\CartaDePrueba;
use Tests\Clientes\ClientesDePrueba;
use Tests\Comercial\Servidor\ComercialDePrueba;
use Tests\Comprobantes\ComprobantesDePrueba;
use Tests\Costeo\Servidor\CostosDePrueba;
use Tests\Dispositivos\EquipoDePrueba;
use Tests\Permisos\Servidor\Equipo;
use Tests\Personal\Servidor\PersonalDePrueba;

conDosEmpresas();

function rutaDeA(string $uri, Closure $responder): void
{
    $empresa = test()->a->id;
    Route::get($uri, function (string ...$parametros) use ($empresa, $responder) {
        Tenancy::fijar($empresa);

        return $responder(...array_values($parametros));
    });
}

function fugasDeLasRutas(): array
{
    $conEquipo = fn (EmpresaDePrueba $empresa, string $nombre) => $empresa->con(...[
        'usuarioId' => Entrada::persona($empresa->id, $nombre, RolDeFabrica::Dueno),
        'rolId' => Tenancy::ejecutarComo($empresa->id, fn () => Equipo::rol(RolDeFabrica::Mozo)),
        ...CartaDePrueba::crear($empresa),
        ...PersonalDePrueba::crear($empresa),
        'impresoraId' => Tenancy::ejecutarComo($empresa->id, fn () => Impresora::query()->create(['local_id' => $empresa->localId, 'nombre' => 'Barra', 'ip' => '192.168.1.50', 'uso' => 'ambos'])->id),
    ]);
    $propia = ComprobantesDePrueba::agregarA(ComercialDePrueba::agregarA(CadenaDePrueba::agregarA(CanalesDePrueba::agregarA(CostosDePrueba::agregarA(ClientesDePrueba::agregarA($conEquipo(test()->a, 'Ana')))))));
    $ajena = ComprobantesDePrueba::agregarA(ComercialDePrueba::agregarA(CadenaDePrueba::agregarA(CanalesDePrueba::agregarA(CostosDePrueba::agregarA(ClientesDePrueba::agregarA($conEquipo(test()->b, 'Beto')))))));

    return RecorridoDeRutas::fugas($propia, $ajena, Entrada::token('Ana'), EquipoDePrueba::tokenDelActivo($propia));
}

it('las rutas reales no muestran datos ajenos', function () {
    expect(fugasDeLasRutas())->toBe([]);
});

it('acepta un listado y un detalle correctos', function () {
    rutaDeA('v1/locales', fn () => ['datos' => LocalDePrueba::all()]);
    rutaDeA('v1/locales/{local}', fn (string $id) => ['datos' => LocalDePrueba::findOrFail($id)]);
    rutaDeA('v1/locales/{local}/cajas/{caja}', function (string $local, string $caja) {
        LocalDePrueba::findOrFail($local);

        return ['datos' => DB::table('caja')->where('id', $caja)->first() ?? abort(404)];
    });

    expect(fugasDeLasRutas())->toBe([]);
});

it('nombra la ruta incorrecta', function (string $uri, Closure $responder, string $motivo) {
    rutaDeA('v1/correcta', fn () => ['datos' => []]);
    rutaDeA($uri, $responder);
    Route::get('interna/fuga', fn () => ['id' => $this->b->localId]);

    expect(fugasDeLasRutas())->toBe(["$uri: $motivo"]);
})->with([
    'listado con la conexión del dueño' => [
        'v1/empresas', fn () => ['datos' => DB::connection('dueno')->table('empresa')->whereIn('ruc', ['20111111111', '20222222222'])->orderBy('id')->get(['id'])],
        'muestra un dato ajeno en datos.1.id',
    ],
    'dato ajeno a varios niveles' => [
        'v1/resumen', fn () => ['datos' => [['local' => ['caja_id' => (string) test()->b->cajaId]]]],
        'muestra un dato ajeno en datos.0.local.caja_id',
    ],
    'detalle ajeno que responde 403' => [
        'v1/locales/{local}', fn (string $id) => LocalDePrueba::find($id) ?? abort(403),
        'responde 403 al pedir local ajeno',
    ],
    'detalle ajeno que responde 200' => [
        'v1/locales/{local}', fn (string $id) => ['nombre' => 'Centro'],
        'responde 200 al pedir local ajeno',
    ],
    'segundo parámetro sin comprobar' => [
        'v1/locales/{local}/cajas/{caja}', fn (string $local, string $caja) => ['datos' => LocalDePrueba::findOrFail($local)],
        'responde 200 al pedir caja ajeno',
    ],
    'parámetro desconocido' => [
        'v1/cosas/{cosa}', fn () => [], 'no se sabe completar el parámetro cosa',
    ],
    'ruta que siempre falla' => [
        'v1/rota', fn () => abort(500), 'responde 500 con datos propios',
    ],
    'detalle que nunca encuentra nada' => [
        'v1/mesas/{mesa}', fn () => abort(404), 'responde 404 con datos propios',
    ],
    'respuesta que no es JSON' => [
        'v1/exportar', fn () => response('id;nombre'), 'no responde JSON y no se puede revisar',
    ],
]);
