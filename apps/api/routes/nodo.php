<?php

use Core\Auth\Acceso\ExigirSesion;
use Illuminate\Support\Facades\Route;
use Pos\Api\ExigirPermiso;
use Pos\Api\Nodo\ExigirNodo;
use Pos\Api\Nodo\NodoController;
use Pos\Api\Nodo\NodosController;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Configuracion\Impresora;
use Pos\Infrastructure\Nodo\Nodo;

Route::pattern('nodo', '[0-9a-fA-F]{8}(?:-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}');

Route::controller(NodoController::class)->group(function (): void {
    Route::post('nodo/registro', 'registrar');
    Route::post('nodo/contacto', 'contactar')->middleware(ExigirNodo::class);
    Route::post('nodo/comandas', 'recibir')->middleware(ExigirNodo::AUNQUE_ESTE_RETIRADO);
});

Route::controller(NodosController::class)->middleware(ExigirSesion::class)->group(function (): void {
    $enSuImpresora = ExigirPermiso::enRegistro(Capacidad::ConfiguracionEditar, 'impresora', Impresora::class);

    Route::get('nodos', 'listar')->middleware(ExigirPermiso::segunLocal(Capacidad::DispositivoRegistrar));
    Route::post('nodos/enlace', 'crearEnlace')->middleware(ExigirPermiso::enLocal(Capacidad::DispositivoRegistrar));
    Route::post('nodos/{nodo}/retiro', 'retirar')
        ->middleware([ExigirPermiso::enRegistro(Capacidad::DispositivoRegistrar, 'nodo', Nodo::class), 'evitar-repetidos']);
    Route::get('impresoras/{impresora}/prueba', 'verPrueba')->middleware($enSuImpresora);
    Route::post('impresoras/{impresora}/prueba', 'probar')->middleware([$enSuImpresora, 'evitar-repetidos']);
});
