<?php

use Core\Auth\Acceso\ExigirSesion;
use Illuminate\Support\Facades\Route;
use Pos\Api\Clientes\ClientesController;
use Pos\Api\Clientes\TarjetasDeRegaloController;
use Pos\Api\Dispositivos\ExigirSesionODispositivo;
use Pos\Api\Eventos\ContenidoController;
use Pos\Api\Eventos\CotizacionesController;
use Pos\Api\Eventos\ReporteDeEventosController;
use Pos\Api\ExigirPermiso;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Eventos\Cotizacion;

foreach (['cliente', 'direccion', 'cotizacion', 'linea', 'cargo', 'adelanto', 'tarjeta'] as $parametro) {
    Route::pattern($parametro, '[1-9][0-9]{0,17}');
}

Route::post('tarjetas-regalo/consulta', [TarjetasDeRegaloController::class, 'consultar'])
    ->middleware([ExigirSesionODispositivo::class, ExigirPermiso::enLocal(Capacidad::VentaCobrar), 'evitar-repetidos']);

Route::middleware(ExigirSesion::class)->group(function (): void {
    Route::controller(ClientesController::class)->group(function (): void {
        Route::middleware(ExigirPermiso::enEmpresa(Capacidad::ConfiguracionEditar))->group(function (): void {
            Route::get('clientes', 'listar');
            Route::get('clientes/{cliente}', 'ver');
            Route::patch('clientes/{cliente}', 'editar');
            Route::middleware('evitar-repetidos')->group(function (): void {
                Route::post('clientes', 'crear');
                Route::post('clientes/{cliente}/direcciones', 'agregarDireccion');
                Route::post('clientes/{cliente}/direcciones/{direccion}/retiro', 'retirarDireccion');
                Route::post('clientes/{cliente}/consentimientos', 'consentir');
            });
        });
        Route::middleware(ExigirPermiso::enEmpresa(Capacidad::DatosExportar))->group(function (): void {
            Route::get('clientes/{cliente}/exportacion', 'exportar');
            Route::post('clientes/{cliente}/anonimizacion', 'anonimizar')->middleware('evitar-repetidos');
        });
    });

    Route::controller(TarjetasDeRegaloController::class)->group(function (): void {
        Route::middleware(ExigirPermiso::enEmpresa(Capacidad::ConfiguracionEditar))->group(function (): void {
            Route::get('tarjetas-regalo', 'listar');
            Route::get('tarjetas-regalo/{tarjeta}', 'ver');
            Route::middleware('evitar-repetidos')->group(function (): void {
                Route::post('tarjetas-regalo', 'emitir');
                Route::post('tarjetas-regalo/{tarjeta}/anulacion', 'anular');
            });
        });
        Route::get('reportes/pasivo-tarjetas-regalo', 'pasivo')->middleware(ExigirPermiso::enEmpresa(Capacidad::ReporteFinanciero));
    });

    Route::get('reportes/eventos', ReporteDeEventosController::class)->middleware(ExigirPermiso::segunLocal(Capacidad::ReporteFinanciero));

    Route::controller(CotizacionesController::class)->group(function (): void {
        Route::get('cotizaciones', 'listar')->middleware(ExigirPermiso::segunLocal(Capacidad::ConfiguracionEditar));
        Route::post('cotizaciones', 'crear')->middleware([ExigirPermiso::enLocal(Capacidad::ConfiguracionEditar), 'evitar-repetidos']);
    });
    Route::prefix('cotizaciones/{cotizacion}')->middleware(ExigirPermiso::enRegistro(Capacidad::ConfiguracionEditar, 'cotizacion', Cotizacion::class))->group(function (): void {
        Route::controller(CotizacionesController::class)->group(function (): void {
            Route::get('', 'ver');
            Route::get('platos', 'platos');
            Route::get('documento', 'documento');
            Route::patch('', 'editar');
            Route::post('estado', 'cambiarEstado')->middleware('evitar-repetidos');
        });
        Route::controller(ContenidoController::class)->group(function (): void {
            Route::patch('lineas/{linea}', 'editarLinea');
            Route::patch('cargos/{cargo}', 'editarCargo');
            Route::middleware('evitar-repetidos')->group(function (): void {
                Route::post('lineas', 'agregarLinea');
                Route::post('lineas/{linea}/retiro', 'retirarLinea');
                Route::post('cargos', 'agregarCargo');
                Route::post('cargos/{cargo}/retiro', 'retirarCargo');
                Route::post('adelantos', 'registrarAdelanto');
                Route::post('adelantos/{adelanto}/anulacion', 'anularAdelanto');
            });
        });
    });
});
