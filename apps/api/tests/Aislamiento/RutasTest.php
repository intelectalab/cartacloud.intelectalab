<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Aislamiento\Modelos\LocalDePrueba;
use Tests\Aislamiento\RecorridoDeRutas;

conDosEmpresas();

function rutaDeA(string $uri, Closure $responder): void
{
    $empresa = test()->a->id;
    Route::get($uri, function (string ...$parametros) use ($empresa, $responder) {
        Tenancy::fijar($empresa);

        return $responder(...array_values($parametros));
    });
}

it('las rutas reales no muestran datos ajenos', function () {
    expect(RecorridoDeRutas::fugas($this->a, $this->b))->toBe([]);
});

it('acepta un listado y un detalle correctos', function () {
    rutaDeA('v1/locales', fn () => ['datos' => LocalDePrueba::all()]);
    rutaDeA('v1/locales/{local}', fn (string $id) => ['datos' => LocalDePrueba::findOrFail($id)]);
    rutaDeA('v1/locales/{local}/cajas/{caja}', function (string $local, string $caja) {
        LocalDePrueba::findOrFail($local);

        return ['datos' => DB::table('caja')->where('id', $caja)->first() ?? abort(404)];
    });

    expect(RecorridoDeRutas::fugas($this->a, $this->b))->toBe([]);
});

it('nombra la ruta incorrecta', function (string $uri, Closure $responder, string $motivo) {
    rutaDeA('v1/correcta', fn () => ['datos' => []]);
    rutaDeA($uri, $responder);
    Route::get('interna/fuga', fn () => ['id' => $this->b->localId]);

    expect(RecorridoDeRutas::fugas($this->a, $this->b))->toBe(["$uri: $motivo"]);
})->with([
    'listado con la conexión del dueño' => [
        'v1/empresas', fn () => ['datos' => DB::connection('dueno')->table('empresa')->get(['id'])],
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
