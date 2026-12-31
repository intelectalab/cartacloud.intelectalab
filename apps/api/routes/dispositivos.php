<?php

use Core\Auth\Acceso\ExigirSesion;
use Illuminate\Support\Facades\Route;
use Pos\Api\Clientes\TarjetasDeRegaloController;
use Pos\Api\Dispositivos\EquiposController;
use Pos\Api\Dispositivos\EquiposDelSalonController;
use Pos\Api\Dispositivos\ExigirDispositivo;
use Pos\Api\Dispositivos\RegistroController;
use Pos\Api\ExigirPermiso;
use Pos\Api\Sincronizacion\CargaController;
use Pos\Api\Sincronizacion\DescargaController;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Configuracion\Caja;
use Pos\Infrastructure\Dispositivos\Dispositivo;

Route::pattern('dispositivo', '[0-9a-fA-F]{8}(?:-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}');

$enSuCaja = ExigirPermiso::enRegistro(Capacidad::DispositivoRegistrar, 'caja', Caja::class);

Route::post('dispositivos/registro', RegistroController::class);
Route::get('sync/descarga', DescargaController::class)->middleware(ExigirDispositivo::class);
Route::post('sync/carga', CargaController::class)->middleware(ExigirDispositivo::AUNQUE_ESTE_REVOCADO);

Route::post('tarjetas-regalo/venta', [TarjetasDeRegaloController::class, 'emitir'])
    ->middleware([ExigirDispositivo::CON_PERSONA, ExigirPermiso::enLocal(Capacidad::CajaMovimiento), 'evitar-repetidos']);

Route::controller(EquiposDelSalonController::class)->middleware(ExigirSesion::class)->group(function (): void {
    Route::get('equipos-salon', 'listar')->middleware(ExigirPermiso::segunLocal(Capacidad::DispositivoRegistrar));
    Route::post('equipos-salon/enlace', 'crearEnlace')->middleware(ExigirPermiso::enLocal(Capacidad::DispositivoRegistrar));
    Route::post('equipos-salon/{dispositivo}/retiro', 'revocar')
        ->middleware([ExigirPermiso::enRegistro(Capacidad::DispositivoRegistrar, 'dispositivo', Dispositivo::class), 'evitar-repetidos']);
});

Route::controller(EquiposController::class)->group(function () use ($enSuCaja): void {
    Route::post('cajas/{caja}/liberar', 'liberar')->middleware([ExigirDispositivo::CON_PERSONA, $enSuCaja, 'evitar-repetidos']);
    Route::middleware(ExigirSesion::class)->group(function () use ($enSuCaja): void {
        Route::get('equipos', 'listar')->middleware(ExigirPermiso::segunLocal(Capacidad::DispositivoRegistrar));
        Route::get('equipos/{caja}', 'ver')->middleware($enSuCaja);
        Route::post('cajas/{caja}/enlace', 'crearEnlace')->middleware($enSuCaja);
        Route::post('cajas/{caja}/traspaso-forzado', 'forzar')->middleware([$enSuCaja, 'evitar-repetidos']);
    });
});
