<?php

use Core\Auth\Acceso\AccesoController;
use Core\Auth\Acceso\ExigirSesion;
use Illuminate\Support\Facades\Route;
use Pos\Api\Acceso\PersonasController;
use Pos\Api\Acceso\RolesController;
use Pos\Api\Acceso\SesionController;
use Pos\Api\Caja\AutorizacionDeCierreController;
use Pos\Api\Caja\CierreDeTurnoController;
use Pos\Api\Dispositivos\ExigirSesionODispositivo;
use Pos\Api\ExigirPermiso;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Caja\TurnoDeCaja;
use Pos\Infrastructure\Permisos\AsignacionDeRol;

Route::pattern('usuario', '[1-9][0-9]{0,17}');
Route::pattern('rol', '[1-9][0-9]{0,17}');
Route::pattern('asignacion', '[1-9][0-9]{0,17}');

Route::controller(AccesoController::class)->group(function (): void {
    Route::post('sesion', 'entrar');
    Route::post('acceso/contrasena', 'crearContrasena');
    Route::middleware(ExigirSesion::class)->group(function (): void {
        Route::post('sesion/cierre', 'salir');
        Route::post('sesion/segundo-factor', 'prepararSegundoFactor');
        Route::post('sesion/segundo-factor/confirmacion', 'confirmarSegundoFactor');
        Route::post('sesion/segundo-factor/baja', 'quitarSegundoFactor');
    });
});

Route::middleware(ExigirSesionODispositivo::class)->group(function (): void {
    Route::post('turnos/{turno}/autorizaciones/pin', [AutorizacionDeCierreController::class, 'conPin'])
        ->middleware(ExigirPermiso::enRegistro(Capacidad::TurnoCerrar, 'turno', TurnoDeCaja::class));
    Route::post('turnos/{turno}/autorizaciones', [AutorizacionDeCierreController::class, 'desdeSuDispositivo'])
        ->middleware([ExigirPermiso::enRegistro(Capacidad::TurnoCerrarConFaltante, 'turno', TurnoDeCaja::class), 'evitar-repetidos']);
    Route::post('turnos/{turno}/cierre', CierreDeTurnoController::class)
        ->middleware([ExigirPermiso::enRegistro(Capacidad::TurnoCerrar, 'turno', TurnoDeCaja::class), 'evitar-repetidos']);
});

Route::middleware(ExigirSesion::class)->group(function (): void {
    Route::get('sesion', SesionController::class);

    Route::controller(PersonasController::class)->group(function (): void {
        Route::middleware(ExigirPermiso::enAlgunLugar(Capacidad::UsuarioGestionar))->group(function (): void {
            Route::get('usuarios', 'listar');
            Route::get('usuarios/{usuario}', 'ver');
        });
        Route::middleware(ExigirPermiso::enEmpresa(Capacidad::UsuarioGestionar))->group(function (): void {
            Route::patch('usuarios/{usuario}', 'editar');
            Route::post('usuarios/{usuario}/acceso', 'darAcceso');
            Route::post('usuarios/{usuario}/pin', 'ponerPin');
            Route::middleware('evitar-repetidos')->group(function (): void {
                Route::post('usuarios', 'crear');
                Route::post('usuarios/{usuario}/baja', 'desactivar');
                Route::post('usuarios/{usuario}/alta', 'activar');
            });
        });
        Route::post('usuarios/{usuario}/asignaciones', 'asignar')
            ->middleware([ExigirPermiso::segunLocal(Capacidad::UsuarioGestionar), 'evitar-repetidos']);
        Route::post('asignaciones/{asignacion}/retiro', 'retirar')
            ->middleware([ExigirPermiso::enRegistro(Capacidad::UsuarioGestionar, 'asignacion', AsignacionDeRol::class), 'evitar-repetidos']);
    });

    Route::controller(RolesController::class)->group(function (): void {
        Route::get('roles', 'listar')->middleware(ExigirPermiso::enAlgunLugar(Capacidad::UsuarioGestionar));
        Route::middleware(ExigirPermiso::enEmpresa(Capacidad::RolGestionar))->group(function (): void {
            Route::get('capacidades', 'capacidades');
            Route::get('roles/{rol}', 'ver');
            Route::patch('roles/{rol}', 'editar');
            Route::middleware('evitar-repetidos')->group(function (): void {
                Route::post('roles', 'crear');
                Route::post('roles/{rol}/permisos', 'darPermiso');
                Route::post('roles/{rol}/permisos/retiro', 'retirarPermiso');
                Route::post('roles/{rol}/baja', 'archivar');
            });
        });
    });
});

require __DIR__.'/carta.php';
require __DIR__.'/configuracion.php';
require __DIR__.'/personal.php';
require __DIR__.'/reportes.php';
require __DIR__.'/costos.php';
require __DIR__.'/clientes.php';
require __DIR__.'/dispositivos.php';
require __DIR__.'/sitio.php';
require __DIR__.'/gestion.php';
require __DIR__.'/interno.php';
require __DIR__.'/cadena.php';
require __DIR__.'/canales.php';
require __DIR__.'/comercial.php';
require __DIR__.'/nodo.php';
require __DIR__.'/sunat.php';
