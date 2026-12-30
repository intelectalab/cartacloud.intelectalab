<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Aislamiento\Modelos\LocalDePrueba;
use Tests\Api\ComoEmpresa;
use Tests\ConBaseDeDatos;

require __DIR__.'/../../vendor/autoload.php';

[, $empresaId, $clave, $esperaMs, $soltar] = $argv;

$aplicacion = require __DIR__.'/../../bootstrap/app.php';
$nucleo = $aplicacion->make(Kernel::class);
$nucleo->bootstrap();

$protector = new class
{
    use ConBaseDeDatos;
};
$protector::exigirBaseDePruebas(DB::scalar('select current_database()'));
config(['api.espera_de_repetidos_ms' => (int) $esperaMs]);

$esperarHasta = function (bool $hayOtraEsperando): void {
    $limite = microtime(true) + 10;
    while (DB::scalar('select exists (select from pg_locks where not granted)') !== $hayOtraEsperando) {
        if (microtime(true) > $limite) {
            throw new RuntimeException('La otra petición no llegó a tiempo.');
        }
        usleep(20_000);
    }
};

Route::middleware('api')->prefix('v1')->group(fn () => Route::post('locales', function () use ($esperarHasta, $soltar) {
    $local = LocalDePrueba::create(['nombre' => 'Simultáneo', 'direccion' => 'Av. 1']);
    fwrite(STDOUT, "dentro\n");
    $esperarHasta(true);
    if ($soltar === 'al-rendirse') {
        $esperarHasta(false);
    }

    return response()->json(['id' => $local->id], 201);
})->middleware([ComoEmpresa::class.":$empresaId", 'evitar-repetidos']));

$peticion = Request::create('/v1/locales', 'POST', server: [
    'CONTENT_TYPE' => 'application/json', 'HTTP_IDEMPOTENCY_KEY' => $clave,
], content: '{"nombre":"Simultáneo"}');
$respuesta = $nucleo->handle($peticion);

fwrite(STDOUT, json_encode(['estado' => $respuesta->getStatusCode(), 'contenido' => $respuesta->getContent()])."\n");
