<?php

use Core\Auth\Acceso\ExigirSesion;
use Illuminate\Support\Facades\Route;
use Pos\Api\Cadena\AuditoriasController;
use Pos\Api\Cadena\CartaMaestraController;
use Pos\Api\Cadena\CopiaDeLocalController;
use Pos\Api\Cadena\CumplimientoController;
use Pos\Api\Cadena\FranquiciasController;
use Pos\Api\Cadena\IncidenciasController;
use Pos\Api\Cadena\ListasController;
use Pos\Api\Cadena\LotesController;
use Pos\Api\Cadena\MiMarcaController;
use Pos\Api\Cadena\PedidosCentralController;
use Pos\Api\Cadena\PlantillasController;
use Pos\Api\ExigirPermiso;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Cadena\Ejecucion;
use Pos\Infrastructure\Cadena\Incidencia;
use Pos\Infrastructure\Cadena\PedidoCentral;

foreach (['plantilla', 'item', 'incidencia', 'franquicia', 'invitacion', 'regalia', 'excepcion', 'lote', 'pedidoCentral'] as $parametro) {
    Route::pattern($parametro, '[1-9][0-9]{0,17}');
}
Route::pattern('ejecucion', '[0-9a-fA-F]{8}(?:-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}');

Route::middleware(ExigirSesion::class)->group(function (): void {
    Route::controller(PlantillasController::class)->group(function (): void {
        Route::middleware(ExigirPermiso::enAlgunLugar(Capacidad::ConfiguracionEditar, Capacidad::TurnoCerrar, Capacidad::ReporteOperativo))->group(function (): void {
            Route::get('listas-control', 'listar');
            Route::get('listas-control/{plantilla}', 'ver');
        });
        Route::middleware(ExigirPermiso::enEmpresa(Capacidad::ConfiguracionEditar))->group(function (): void {
            Route::patch('listas-control/{plantilla}', 'editar');
            Route::middleware('evitar-repetidos')->group(function (): void {
                Route::post('listas-control', 'crear');
                Route::post('listas-control/{plantilla}/baja', 'archivar');
                Route::post('listas-control/{plantilla}/alta', 'reactivar');
            });
        });
    });

    $verListas = ExigirPermiso::enAlgunLugar(Capacidad::TurnoCerrar, Capacidad::ReporteOperativo);
    Route::controller(ListasController::class)->group(function () use ($verListas): void {
        Route::middleware($verListas)->group(function (): void {
            Route::get('listas-llenadas', 'listar');
            Route::get('listas-llenadas/{ejecucion}', 'ver');
            Route::get('listas-llenadas/{ejecucion}/fotos/{item}', 'foto');
        });
        Route::post('listas-llenadas', 'empezar')->middleware([ExigirPermiso::enLocal(Capacidad::TurnoCerrar), 'evitar-repetidos']);
        Route::middleware([ExigirPermiso::enRegistro(Capacidad::TurnoCerrar, 'ejecucion', Ejecucion::class), 'evitar-repetidos'])->group(function (): void {
            Route::post('listas-llenadas/{ejecucion}/respuestas', 'responder');
            Route::post('listas-llenadas/{ejecucion}/firma', 'firmar');
            Route::post('listas-llenadas/{ejecucion}/anulacion', 'anular');
        });
    });

    Route::controller(IncidenciasController::class)->group(function () use ($verListas): void {
        Route::get('incidencias', 'listar')->middleware($verListas);
        Route::get('incidencias/{incidencia}', 'ver')->middleware($verListas);
        Route::post('incidencias', 'reportar')->middleware([ExigirPermiso::enLocal(Capacidad::TurnoCerrar), 'evitar-repetidos']);
        Route::middleware([ExigirPermiso::enRegistro(Capacidad::ReporteOperativo, 'incidencia', Incidencia::class), 'evitar-repetidos'])->group(function (): void {
            Route::post('incidencias/{incidencia}/atencion', 'atender');
            Route::post('incidencias/{incidencia}/solucion', 'resolver');
        });
    });

    Route::get('reportes/listas-control', CumplimientoController::class)->middleware($verListas);
    Route::get('reportes/auditorias', AuditoriasController::class)->middleware(ExigirPermiso::enEmpresa(Capacidad::CadenaComparar));

    Route::controller(CopiaDeLocalController::class)->middleware(ExigirPermiso::enEmpresa(Capacidad::ConfiguracionEditar))->group(function (): void {
        Route::get('locales/{local}/copia', 'ver');
        Route::post('locales/{local}/copia', 'copiar')->middleware('evitar-repetidos');
    });

    Route::middleware(ExigirPermiso::enEmpresa(Capacidad::FranquiciaGestionar))->group(function (): void {
        Route::controller(FranquiciasController::class)->group(function (): void {
            Route::get('franquicias', 'listar');
            Route::get('franquicias/invitaciones', 'invitaciones');
            Route::post('franquicias/invitaciones', 'invitar');
            Route::get('franquicias/{franquicia}', 'ver');
            Route::patch('franquicias/{franquicia}', 'editar');
            Route::get('franquicias/{franquicia}/calculo', 'calcular');
            Route::get('regalias', 'regalias');
            Route::get('regalias/{regalia}', 'verRegalia');
            Route::get('reportes/franquicias', 'comparar');
            Route::middleware('evitar-repetidos')->group(function (): void {
                Route::post('franquicias/invitaciones/{invitacion}/anulacion', 'anularInvitacion');
                Route::post('franquicias/{franquicia}/baja', 'terminar');
                Route::post('franquicias/{franquicia}/regalias', 'preparar');
                Route::post('regalias/{regalia}/anulacion', 'anularRegalia');
            });
        });
        Route::controller(CartaMaestraController::class)->group(function (): void {
            Route::get('carta-maestra', 'ver');
            Route::get('franquicias/{franquicia}/excepciones', 'excepciones');
            Route::middleware('evitar-repetidos')->group(function (): void {
                Route::post('carta-maestra', 'publicar');
                Route::post('franquicias/{franquicia}/excepciones', 'autorizar');
                Route::post('excepciones-carta/{excepcion}/retiro', 'retirar');
            });
        });
        Route::controller(MiMarcaController::class)->group(function (): void {
            Route::get('mi-marca', 'ver');
            Route::get('mi-marca/carta', 'carta');
            Route::patch('mi-marca', 'compartir');
            Route::post('mi-marca/invitacion', 'leerInvitacion');
            Route::middleware('evitar-repetidos')->group(function (): void {
                Route::post('mi-marca', 'unirse');
                Route::post('mi-marca/baja', 'dejar');
                Route::post('mi-marca/carta', 'adoptar');
            });
        });
    });

    Route::controller(LotesController::class)->middleware(ExigirPermiso::enEmpresa(Capacidad::CocinaCentralGestionar))->group(function (): void {
        Route::get('lotes', 'listar');
        Route::get('lotes/{lote}', 'ver');
        Route::post('lotes', 'registrar')->middleware('evitar-repetidos');
        Route::get('reportes/cocina-central', 'resumen');
    });

    Route::controller(PedidosCentralController::class)->group(function (): void {
        Route::middleware(ExigirPermiso::enAlgunLugar(Capacidad::InventarioMover, Capacidad::CocinaCentralGestionar))->group(function (): void {
            Route::get('pedidos-central', 'listar');
            Route::get('pedidos-central/centrales', 'centrales');
            Route::get('pedidos-central/{pedidoCentral}', 'ver');
        });
        Route::post('pedidos-central', 'pedir')->middleware([ExigirPermiso::enLocal(Capacidad::InventarioMover, 'local_origen_id'), 'evitar-repetidos']);
        Route::post('pedidos-central/{pedidoCentral}/despacho', 'despachar')->middleware([ExigirPermiso::enEmpresa(Capacidad::CocinaCentralGestionar), 'evitar-repetidos']);
        Route::middleware([ExigirPermiso::enRegistro(Capacidad::InventarioMover, 'pedidoCentral', PedidoCentral::class), 'evitar-repetidos'])->group(function (): void {
            Route::post('pedidos-central/{pedidoCentral}/recepcion', 'recibir');
            Route::post('pedidos-central/{pedidoCentral}/anulacion', 'anular');
        });
    });
});
