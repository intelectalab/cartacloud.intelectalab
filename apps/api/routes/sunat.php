<?php

use Core\Auth\Acceso\ExigirSesion;
use Illuminate\Support\Facades\Route;
use Pos\Api\Comprobantes\ComprobantesController;
use Pos\Api\Comprobantes\SunatController;
use Pos\Api\ExigirPermiso;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Comprobantes\Comprobante;
use Pos\Infrastructure\Sincronizacion\VentaRecibida;

Route::middleware(ExigirSesion::class)->group(function (): void {
    Route::controller(ComprobantesController::class)->group(function (): void {
        Route::get('comprobantes', 'listar')->middleware(ExigirPermiso::segunLocal(Capacidad::ReporteOperativo));
        Route::get('comprobantes/resumen', 'cifras')->middleware(ExigirPermiso::segunLocal(Capacidad::ReporteOperativo));
        Route::get('comprobantes/por-atender', 'porAtender')->middleware(ExigirPermiso::segunLocal(Capacidad::ReporteOperativo));
        Route::post('comprobantes', 'emitir')->middleware([ExigirPermiso::enLocal(Capacidad::VentaCobrar), 'evitar-repetidos']);
        Route::middleware(ExigirPermiso::enRegistro(Capacidad::ReporteOperativo, 'comprobante', Comprobante::class))->group(function (): void {
            Route::get('comprobantes/{comprobante}', 'ver');
            Route::get('comprobantes/{comprobante}/xml', 'xml');
            Route::get('comprobantes/{comprobante}/constancia', 'constancia');
        });
        Route::middleware([ExigirPermiso::enRegistro(Capacidad::ComprobanteAnular, 'comprobante', Comprobante::class), 'evitar-repetidos'])->group(function (): void {
            Route::post('comprobantes/{comprobante}/nota-credito', 'nota');
            Route::post('comprobantes/{comprobante}/baja', 'darDeBaja');
            Route::post('comprobantes/{comprobante}/reintento', 'reintentar');
        });
        Route::post('ventas/{venta}/boleta-a-factura', 'cambiarAFactura')
            ->middleware([ExigirPermiso::enRegistro(Capacidad::ComprobanteAnular, 'venta', VentaRecibida::class), 'evitar-repetidos']);
    });

    Route::middleware(ExigirPermiso::enEmpresa(Capacidad::ConfiguracionEditar))->controller(SunatController::class)->group(function (): void {
        Route::get('configuracion/sunat', 'ver');
        Route::post('configuracion/sunat/credencial', 'guardar');
        Route::post('configuracion/sunat/credencial/retiro', 'retirar')->middleware('evitar-repetidos');
    });
});
