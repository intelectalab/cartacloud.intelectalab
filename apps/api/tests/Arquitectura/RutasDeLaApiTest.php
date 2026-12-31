<?php

use Core\Api\EvitarRepetidos;
use Illuminate\Support\Facades\Route;
use Pos\Api\ExigirPermiso;
use Pos\Domain\Permisos\Capacidad;
use Tests\Arquitectura\RutasDeLaApi;

function incumplimientosDe(Closure $registrar, bool $conPermiso = true): array
{
    $antes = Route::getRoutes()->getRoutes();
    $conPermiso ? Route::middleware(ExigirPermiso::enEmpresa(Capacidad::CatalogoEditar))->group($registrar) : $registrar();

    return RutasDeLaApi::incumplimientos(array_filter(
        Route::getRoutes()->getRoutes(),
        fn ($ruta) => ! in_array($ruta, $antes, true),
    ));
}

it('las rutas reales cumplen las reglas de la API', function () {
    expect(RutasDeLaApi::incumplimientos(Route::getRoutes()->getRoutes()))->toBe([]);
});

it('nombra la ruta que incumple', function (Closure $registrar, array $esperado) {
    expect(incumplimientosDe($registrar))->toBe($esperado);
})->with([
    'fuera de v1' => [fn () => Route::get('locales', fn () => []), ['GET locales: no empieza por v1/']],
    'prefijo parecido' => [fn () => Route::get('v10/locales', fn () => []), ['GET v10/locales: no empieza por v1/']],
    'borra' => [fn () => Route::delete('v1/locales/{id}', fn () => []), ['DELETE v1/locales/{id}: usa DELETE']],
    'reemplaza' => [fn () => Route::put('v1/locales/{id}', fn () => []), ['PUT v1/locales/{id}: usa PUT']],
    'crea sin clave' => [fn () => Route::post('v1/locales', fn () => []), ['POST v1/locales: no usa evitar-repetidos']],
    'quita la protección' => [
        fn () => Route::post('v1/locales', fn () => [])->middleware('evitar-repetidos')->withoutMiddleware('evitar-repetidos'),
        ['POST v1/locales: no usa evitar-repetidos'],
    ],
    'varios a la vez' => [fn () => Route::match(['POST', 'PUT', 'DELETE'], 'v1/locales', fn () => []), [
        'POST|PUT|DELETE v1/locales: usa DELETE',
        'POST|PUT|DELETE v1/locales: usa PUT',
        'POST|PUT|DELETE v1/locales: no usa evitar-repetidos',
    ]],
]);

it('acepta las rutas correctas y las excepciones', function () {
    expect(incumplimientosDe(function () {
        Route::get('v1/locales', fn () => []);
        Route::patch('v1/locales/{id}', fn () => []);
        Route::post('v1/locales', fn () => [])->middleware('evitar-repetidos');
        foreach (['sync/carga', 'dispositivos/registro', 'prospectos', 'ia/pedido-whatsapp'] as $excepcion) {
            Route::post("v1/$excepcion", fn () => []);
        }
    }))->toBe([]);
});

it('toda ruta declara su permiso, salvo las excepciones', function () {
    expect(incumplimientosDe(function () {
        Route::get('v1/locales', fn () => []);
        Route::post('v1/prospectos', fn () => []);
    }, conPermiso: false))->toBe(['GET v1/locales: no declara su permiso']);
});

it('el permiso se comprueba antes que los repetidos y que la búsqueda de registros', function () {
    $permiso = ExigirPermiso::enEmpresa(Capacidad::CatalogoEditar);

    expect(incumplimientosDe(function () use ($permiso) {
        Route::post('v1/correcta', fn () => [])->middleware(['api', $permiso, 'evitar-repetidos']);
        Route::post('v1/al-reves', fn () => [])->middleware([EvitarRepetidos::class, $permiso]);
    }, conPermiso: false))->toBe(['POST v1/al-reves: evita repetidos antes de comprobar el permiso']);
});
