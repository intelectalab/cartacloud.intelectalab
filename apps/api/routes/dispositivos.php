<?php

use Core\Auth\Acceso\ExigirSesion;
use Illuminate\Support\Facades\Route;
use Pos\Api\Dispositivos\EquiposController;
use Pos\Api\Dispositivos\ExigirDispositivo;
use Pos\Api\Dispositivos\RegistroController;
use Pos\Api\ExigirPermiso;
use Pos\Api\Sincronizacion\CargaController;
use Pos\Api\Sincronizacion\DescargaController;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Configuracion\Caja;

$enSuCaja = ExigirPermiso::enRegistro(Capacidad::DispositivoRegistrar, 'caja', Caja::class);

Route::post('dispositivos/registro', RegistroController::class);
Route::get('sync/descarga', DescargaController::class)->middleware(ExigirDispositivo::class);
Route::post('sync/carga', CargaController::class)->middleware(ExigirDispositivo::AUNQUE_ESTE_REVOCADO);

Route::controller(EquiposController::class)->group(function () use ($enSuCaja): void {
    Route::post('cajas/{caja}/liberar', 'liberar')->middleware([ExigirDispositivo::CON_PERSONA, $enSuCaja, 'evitar-repetidos']);
    Route::middleware(ExigirSesion::class)->group(function () use ($enSuCaja): void {
        Route::get('equipos', 'listar')->middleware(ExigirPermiso::segunLocal(Capacidad::DispositivoRegistrar));
        Route::get('equipos/{caja}', 'ver')->middleware($enSuCaja);
        Route::post('cajas/{caja}/enlace', 'crearEnlace')->middleware($enSuCaja);
        Route::post('cajas/{caja}/traspaso-forzado', 'forzar')->middleware([$enSuCaja, 'evitar-repetidos']);
    });
});
