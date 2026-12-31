<?php

use Core\Auth\Acceso\ExigirSesion;
use Illuminate\Support\Facades\Route;
use Pos\Api\Canales\AbrirDireccion;
use Pos\Api\Canales\EnlacesController;
use Pos\Api\Canales\FilaController;
use Pos\Api\Canales\PedidosController;
use Pos\Api\Canales\PortalController;
use Pos\Api\Canales\ReservasController;
use Pos\Api\Canales\SeguimientoController;
use Pos\Api\Canales\ZonasController;
use Pos\Api\Dispositivos\ExigirSesionODispositivo;
use Pos\Api\ExigirPermiso;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Canales\EnlacePublico;
use Pos\Infrastructure\Canales\GrupoEnFila;
use Pos\Infrastructure\Canales\PedidoEnLinea;
use Pos\Infrastructure\Canales\ZonaDeReparto;
use Pos\Infrastructure\Eventos\Reserva;

foreach (['enlace', 'zona', 'reserva'] as $parametro) {
    Route::pattern($parametro, '[1-9][0-9]{0,17}');
}

Route::prefix('publico/enlaces/{codigo}')->middleware(AbrirDireccion::DE_UN_ENLACE)->controller(PortalController::class)->group(function (): void {
    Route::get('', 'ver');
    Route::get('carta', 'carta');
    Route::get('horarios', 'horarios');
    Route::get('fila', 'fila');
    Route::get('listos', 'listos');
    Route::middleware('evitar-repetidos')->group(function (): void {
        Route::post('pedidos', 'pedir');
        Route::post('reservas', 'reservar');
        Route::post('fila', 'unirse');
    });
});

Route::prefix('publico')->middleware(AbrirDireccion::DE_UN_SEGUIMIENTO)->controller(SeguimientoController::class)->group(function (): void {
    Route::get('pedidos/{seguimiento}', 'pedido');
    Route::get('reservas/{seguimiento}', 'reserva');
    Route::get('fila/{seguimiento}', 'fila');
    Route::middleware('evitar-repetidos')->group(function (): void {
        Route::post('pedidos/{seguimiento}/cancelacion', 'cancelarPedido');
        Route::post('reservas/{seguimiento}/cancelacion', 'cancelarReserva');
        Route::post('fila/{seguimiento}/salida', 'salirDeLaFila');
    });
});

Route::middleware(ExigirSesion::class)->group(function (): void {
    Route::controller(EnlacesController::class)->group(function (): void {
        Route::get('enlaces-publicos', 'listar')->middleware(ExigirPermiso::enLocal(Capacidad::ConfiguracionEditar));
        Route::post('enlaces-publicos', 'completar')->middleware([ExigirPermiso::enLocal(Capacidad::ConfiguracionEditar), 'evitar-repetidos']);
        Route::post('enlaces-publicos/{enlace}/renovacion', 'renovar')
            ->middleware([ExigirPermiso::enRegistro(Capacidad::ConfiguracionEditar, 'enlace', EnlacePublico::class), 'evitar-repetidos']);
    });

    Route::controller(ZonasController::class)->group(function (): void {
        $enSuZona = ExigirPermiso::enRegistro(Capacidad::ConfiguracionEditar, 'zona', ZonaDeReparto::class);
        Route::get('zonas-reparto', 'listar')->middleware(ExigirPermiso::segunLocal(Capacidad::ConfiguracionEditar));
        Route::post('zonas-reparto', 'crear')->middleware([ExigirPermiso::enLocal(Capacidad::ConfiguracionEditar), 'evitar-repetidos']);
        Route::get('zonas-reparto/{zona}', 'ver')->middleware($enSuZona);
        Route::patch('zonas-reparto/{zona}', 'editar')->middleware($enSuZona);
        Route::post('zonas-reparto/{zona}/baja', 'archivar')->middleware([$enSuZona, 'evitar-repetidos']);
        Route::post('zonas-reparto/{zona}/alta', 'reactivar')->middleware([$enSuZona, 'evitar-repetidos']);
    });

    Route::get('reportes/fila', [FilaController::class, 'reporte'])->middleware(ExigirPermiso::enLocal(Capacidad::ReporteOperativo));
});

Route::middleware(ExigirSesionODispositivo::class)->group(function (): void {
    Route::controller(PedidosController::class)->group(function (): void {
        $enSuPedido = ExigirPermiso::enRegistro(Capacidad::PedidoTomar, 'pedido', PedidoEnLinea::class);
        Route::get('pedidos-en-linea', 'listar')->middleware(ExigirPermiso::enLocal(Capacidad::PedidoTomar));
        Route::get('pedidos-en-linea/repartidores', 'repartidores')->middleware(ExigirPermiso::enLocal(Capacidad::PedidoTomar));
        Route::get('pedidos-en-linea/{pedido}', 'ver')->middleware($enSuPedido);
        Route::post('pedidos-en-linea/{pedido}/estado', 'cambiarEstado')->middleware([$enSuPedido, 'evitar-repetidos']);
        Route::post('pedidos-en-linea/{pedido}/repartidor', 'asignarRepartidor')->middleware([$enSuPedido, 'evitar-repetidos']);
        Route::post('pedidos-en-linea/{pedido}/venta', 'enlazarVenta')
            ->middleware([ExigirPermiso::enRegistro(Capacidad::VentaCobrar, 'pedido', PedidoEnLinea::class), 'evitar-repetidos']);
    });

    Route::controller(ReservasController::class)->group(function (): void {
        $enSuReserva = ExigirPermiso::enRegistro(Capacidad::MesaAbrir, 'reserva', Reserva::class);
        Route::get('reservas', 'listar')->middleware(ExigirPermiso::enLocal(Capacidad::MesaAbrir));
        Route::get('reservas/horarios', 'horarios')->middleware(ExigirPermiso::enLocal(Capacidad::MesaAbrir));
        Route::post('reservas', 'crear')->middleware([ExigirPermiso::enLocal(Capacidad::MesaAbrir), 'evitar-repetidos']);
        Route::get('reservas/{reserva}', 'ver')->middleware($enSuReserva);
        Route::post('reservas/{reserva}/estado', 'cambiarEstado')->middleware([$enSuReserva, 'evitar-repetidos']);
    });

    Route::controller(FilaController::class)->group(function (): void {
        $enSuEspera = ExigirPermiso::enRegistro(Capacidad::MesaAbrir, 'espera', GrupoEnFila::class);
        Route::get('fila', 'listar')->middleware(ExigirPermiso::enLocal(Capacidad::MesaAbrir));
        Route::post('fila', 'agregar')->middleware([ExigirPermiso::enLocal(Capacidad::MesaAbrir), 'evitar-repetidos']);
        Route::get('fila/{espera}', 'ver')->middleware($enSuEspera);
        Route::post('fila/{espera}/aviso', 'avisar')->middleware([$enSuEspera, 'evitar-repetidos']);
        Route::post('fila/{espera}/resultado', 'resolver')->middleware([$enSuEspera, 'evitar-repetidos']);
    });
});
