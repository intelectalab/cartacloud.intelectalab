<?php

use Core\Auth\Acceso\ExigirSesion;
use Illuminate\Support\Facades\Route;
use Pos\Api\Costeo\CuentasController;
use Pos\Api\Costeo\OrdenesController;
use Pos\Api\ExigirPermiso;
use Pos\Api\Exportacion\ExportacionesController;
use Pos\Api\Sincronizacion\RevisionesController;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Costeo\CuentaPorPagar;
use Pos\Infrastructure\Costeo\OrdenDeCompra;
use Pos\Infrastructure\Costeo\PagoAProveedor;
use Pos\Infrastructure\Sincronizacion\Revision;

foreach (['revision', 'orden', 'cuenta', 'pago'] as $parametro) {
    Route::pattern($parametro, '[1-9][0-9]{0,17}');
}

Route::middleware(ExigirSesion::class)->group(function (): void {
    Route::controller(RevisionesController::class)->group(function (): void {
        $suya = ExigirPermiso::enRegistro(Capacidad::ReporteOperativo, 'revision', Revision::class);
        Route::middleware(ExigirPermiso::segunLocal(Capacidad::ReporteOperativo))->group(function (): void {
            Route::get('revisiones', 'listar');
            Route::get('reportes/revisiones', 'resumen');
        });
        Route::get('revisiones/{revision}', 'ver')->middleware($suya);
        Route::post('revisiones/{revision}/resolucion', 'resolver')->middleware([$suya, 'evitar-repetidos']);
    });

    $comprar = ExigirPermiso::enLocal(Capacidad::CompraRegistrar);
    Route::controller(OrdenesController::class)->group(function () use ($comprar): void {
        $suya = ExigirPermiso::enRegistro(Capacidad::CompraRegistrar, 'orden', OrdenDeCompra::class);
        Route::get('ordenes-compra', 'listar')->middleware($comprar);
        Route::post('ordenes-compra', 'emitir')->middleware([$comprar, 'evitar-repetidos']);
        Route::get('ordenes-compra/{orden}', 'ver')->middleware($suya);
        Route::patch('ordenes-compra/{orden}', 'editar')->middleware($suya);
        Route::post('ordenes-compra/{orden}/cancelacion', 'cancelar')->middleware([$suya, 'evitar-repetidos']);
    });

    Route::controller(CuentasController::class)->group(function () use ($comprar): void {
        $suya = ExigirPermiso::enRegistro(Capacidad::CompraRegistrar, 'cuenta', CuentaPorPagar::class);
        Route::get('cuentas-por-pagar', 'listar')->middleware($comprar);
        Route::get('reportes/cuentas-por-pagar', 'saldos')->middleware($comprar);
        Route::get('cuentas-por-pagar/cajas', 'cajas')->middleware(ExigirPermiso::enLocal(Capacidad::CajaMovimiento));
        Route::get('cuentas-por-pagar/{cuenta}', 'ver')->middleware($suya);
        Route::post('cuentas-por-pagar/{cuenta}/pagos', 'pagar')->middleware([$suya, 'evitar-repetidos']);
        Route::post('pagos-proveedor/{pago}/anulacion', 'anular')
            ->middleware([ExigirPermiso::enRegistro(Capacidad::CompraRegistrar, 'pago', PagoAProveedor::class), 'evitar-repetidos']);
    });

    Route::post('exportaciones', ExportacionesController::class)->middleware(ExigirPermiso::enEmpresa(Capacidad::DatosExportar));
});
