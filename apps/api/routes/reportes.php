<?php

use Core\Auth\Acceso\ExigirSesion;
use Illuminate\Support\Facades\Route;
use Pos\Api\ExigirPermiso;
use Pos\Api\Reportes\ReportesController;
use Pos\Domain\Permisos\Capacidad;

Route::middleware(ExigirSesion::class)->controller(ReportesController::class)->group(function (): void {
    Route::get('avisos', 'avisos');
    Route::get('reportes/red', 'red')->middleware(ExigirPermiso::enEmpresa(Capacidad::CadenaComparar));
    Route::get('reportes/anulaciones', 'anulaciones')->middleware(ExigirPermiso::enLocal(Capacidad::ReporteFinanciero));
    Route::middleware(ExigirPermiso::segunLocal(Capacidad::ReporteOperativo))->group(function (): void {
        Route::get('reportes/resumen', 'resumen');
        Route::get('reportes/ventas', 'ventas');
        Route::get('reportes/formas-pago', 'formasDePago');
        Route::get('reportes/causas-anulacion', 'causasDeAnulacion');
        Route::get('reportes/impacto', 'impacto');
    });
});
