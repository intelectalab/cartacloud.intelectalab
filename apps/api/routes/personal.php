<?php

use Core\Auth\Acceso\ExigirSesion;
use Illuminate\Support\Facades\Route;
use Pos\Api\Caja\TurnosDeCajaController;
use Pos\Api\ExigirPermiso;
use Pos\Api\Personal\LiquidacionesController;
use Pos\Api\Personal\MarcacionesController;
use Pos\Api\Personal\PersonalController;
use Pos\Api\Personal\TurnosDePersonalController;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Caja\TurnoDeCaja;
use Pos\Infrastructure\Personal\Liquidacion;
use Pos\Infrastructure\Personal\MarcacionGuardada;
use Pos\Infrastructure\Personal\TurnoPersonal;

foreach (['programado', 'propina', 'recargo'] as $parametro) {
    Route::pattern($parametro, '[1-9][0-9]{0,17}');
}

Route::middleware(ExigirSesion::class)->group(function (): void {
    $programar = Capacidad::PersonalProgramar;

    Route::controller(PersonalController::class)->middleware(ExigirPermiso::segunLocal($programar))->group(function (): void {
        Route::get('personal', 'listar');
        Route::patch('personal/{usuario}', 'ponerCosto');
        Route::get('reportes/costo-laboral', 'costoLaboral');
    });

    Route::controller(TurnosDePersonalController::class)->group(function () use ($programar): void {
        $suyo = ExigirPermiso::enRegistro($programar, 'programado', TurnoPersonal::class);
        Route::get('turnos-personal', 'listar')->middleware(ExigirPermiso::segunLocal($programar));
        Route::post('turnos-personal', 'crear')->middleware([ExigirPermiso::enLocal($programar), 'evitar-repetidos']);
        Route::patch('turnos-personal/{programado}', 'editar')->middleware($suyo);
        Route::post('turnos-personal/{programado}/anulacion', 'anular')->middleware([$suyo, 'evitar-repetidos']);
    });

    Route::controller(MarcacionesController::class)->group(function () use ($programar): void {
        $suya = ExigirPermiso::enRegistro($programar, 'marcacion', MarcacionGuardada::class);
        Route::get('marcaciones', 'listar')->middleware(ExigirPermiso::segunLocal($programar));
        Route::post('marcaciones', 'crear')->middleware([ExigirPermiso::enLocal($programar), 'evitar-repetidos']);
        Route::post('marcaciones/{marcacion}/correccion', 'corregir')->middleware([$suya, 'evitar-repetidos']);
        Route::post('marcaciones/{marcacion}/anulacion', 'anular')->middleware([$suya, 'evitar-repetidos']);
    });

    Route::controller(LiquidacionesController::class)->group(function (): void {
        foreach (['propina' => Capacidad::PropinaLiquidar, 'recargo' => Capacidad::RecargoLiquidar] as $tipo => $liquidar) {
            $ruta = "liquidaciones/{$tipo}s";
            Route::get($ruta, 'listar')->middleware(ExigirPermiso::segunLocal($liquidar));
            Route::get("$ruta/{{$tipo}}", 'ver')->middleware(ExigirPermiso::enRegistro($liquidar, $tipo, Liquidacion::class));
            Route::post("$ruta/calculo", 'calcular')->middleware([ExigirPermiso::enLocal($liquidar), 'evitar-repetidos']);
            Route::post($ruta, 'cerrar')->middleware([ExigirPermiso::enLocal($liquidar), 'evitar-repetidos']);
        }
    });

    Route::controller(TurnosDeCajaController::class)->group(function (): void {
        $consultar = Capacidad::ReporteOperativo;
        Route::get('turnos', 'listar')->middleware(ExigirPermiso::segunLocal($consultar));
        Route::get('turnos/{turno}', 'ver')->middleware(ExigirPermiso::enRegistro($consultar, 'turno', TurnoDeCaja::class));
        Route::get('reportes/cajas', 'cajas')->middleware(ExigirPermiso::segunLocal($consultar));
    });
});
