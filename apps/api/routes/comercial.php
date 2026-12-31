<?php

use Core\Auth\Acceso\ExigirSesion;
use Illuminate\Support\Facades\Route;
use Pos\Api\Comercial\CombosController;
use Pos\Api\Comercial\CuponesController;
use Pos\Api\Comercial\EfectosDeModificadorController;
use Pos\Api\Comercial\ImportacionController;
use Pos\Api\Comercial\PromocionesController;
use Pos\Api\Comercial\PuntosController;
use Pos\Api\Comercial\ResultadosController;
use Pos\Api\Comercial\SugerenciasController;
use Pos\Api\Dispositivos\ExigirSesionODispositivo;
use Pos\Api\ExigirPermiso;
use Pos\Domain\Permisos\Capacidad;

foreach (['combo', 'promocion', 'cupon', 'regla'] as $parametro) {
    Route::pattern($parametro, '[1-9][0-9]{0,17}');
}

Route::post('cupones/comprobacion', [CuponesController::class, 'comprobar'])
    ->middleware([ExigirSesionODispositivo::class, ExigirPermiso::enLocal(Capacidad::VentaCobrar), 'evitar-repetidos']);
Route::get('clientes/{cliente}/puntos', [PuntosController::class, 'delCliente'])
    ->middleware([ExigirSesionODispositivo::class, ExigirPermiso::enAlgunLugar(Capacidad::VentaCobrar, Capacidad::ConfiguracionEditar)]);

Route::middleware(ExigirSesion::class)->group(function (): void {
    Route::middleware(ExigirPermiso::enEmpresa(Capacidad::CatalogoEditar))->group(function (): void {
        Route::controller(CombosController::class)->group(function (): void {
            Route::get('combos', 'listar');
            Route::get('combos/{combo}', 'ver');
            Route::patch('combos/{combo}', 'editar');
            Route::post('combos', 'crear')->middleware('evitar-repetidos');
            Route::post('combos/{combo}/componentes', 'cambiar')->middleware('evitar-repetidos');
        });
        Route::controller(EfectosDeModificadorController::class)->group(function (): void {
            Route::get('modificadores/{modificador}/insumos', 'ver');
            Route::post('modificadores/{modificador}/insumos', 'guardar')->middleware('evitar-repetidos');
        });
        Route::controller(SugerenciasController::class)->group(function (): void {
            Route::get('locales/{local}/sugerencias', 'delHistorial');
            Route::get('reglas-maridaje', 'listar');
            Route::get('reglas-maridaje/{regla}', 'ver');
            Route::patch('reglas-maridaje/{regla}', 'editar');
            Route::middleware('evitar-repetidos')->group(function (): void {
                Route::post('reglas-maridaje', 'crear');
                Route::post('reglas-maridaje/{regla}/baja', 'archivar');
                Route::post('reglas-maridaje/{regla}/alta', 'reactivar');
            });
        });
        Route::controller(ImportacionController::class)->prefix('carta/importacion')->group(function (): void {
            Route::get('plantilla', 'plantilla');
            Route::middleware([ExigirPermiso::enEmpresa(Capacidad::PrecioEditar), 'evitar-repetidos'])->group(function (): void {
                Route::post('revision', 'revisar');
                Route::post('', 'guardar');
            });
        });
    });

    Route::middleware(ExigirPermiso::enEmpresa(Capacidad::PrecioEditar))->group(function (): void {
        Route::controller(PromocionesController::class)->group(function (): void {
            Route::get('promociones', 'listar');
            Route::get('promociones/{promocion}', 'ver');
            Route::patch('promociones/{promocion}', 'editar');
            Route::middleware('evitar-repetidos')->group(function (): void {
                Route::post('promociones', 'crear');
                Route::post('promociones/{promocion}/baja', 'archivar');
                Route::post('promociones/{promocion}/alta', 'reactivar');
            });
        });
        Route::controller(CuponesController::class)->group(function (): void {
            Route::get('promociones/{promocion}/cupones', 'listar');
            Route::middleware('evitar-repetidos')->group(function (): void {
                Route::post('promociones/{promocion}/cupones', 'crear');
                Route::post('cupones/{cupon}/baja', 'archivar');
                Route::post('cupones/{cupon}/alta', 'reactivar');
            });
        });
    });

    Route::controller(PuntosController::class)->middleware(ExigirPermiso::enEmpresa(Capacidad::ConfiguracionEditar))->group(function (): void {
        Route::get('programa-puntos', 'programa');
        Route::patch('programa-puntos', 'configurar');
        Route::post('clientes/{cliente}/puntos', 'ajustar')->middleware('evitar-repetidos');
    });

    Route::controller(ResultadosController::class)->group(function (): void {
        Route::get('reportes/promociones', 'promociones')->middleware(ExigirPermiso::segunLocal(Capacidad::ReporteFinanciero));
        Route::get('reportes/sugerencias', 'sugerencias')->middleware(ExigirPermiso::segunLocal(Capacidad::ReporteFinanciero));
    });
});
