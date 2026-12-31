<?php

use Core\Auth\Interno\AccesoInternoController;
use Core\Auth\Interno\ExigirOperador;
use Illuminate\Support\Facades\Route;
use Pos\Api\Interno\InteresadosController;
use Pos\Api\Interno\SitioController;
use Pos\Api\Sitio\ProspectosController;
use Pos\Api\Sitio\SitioPublicoController;

Route::pattern('prospecto', '[1-9][0-9]{0,17}');
Route::pattern('documento', '[1-9][0-9]{0,17}');
Route::pattern('articulo', '[a-z0-9-]+');

Route::post('prospectos', ProspectosController::class);
Route::get('sitio', [SitioPublicoController::class, 'ver']);
Route::get('sitio/articulos/{articulo}', [SitioPublicoController::class, 'articulo']);

Route::prefix('backoffice')->group(function (): void {
    Route::post('sesion', [AccesoInternoController::class, 'entrar']);
    Route::post('acceso/contrasena', [AccesoInternoController::class, 'crearContrasena']);

    Route::middleware(ExigirOperador::class)->group(function (): void {
        Route::get('sesion', [AccesoInternoController::class, 'ver']);
        Route::post('sesion/cierre', [AccesoInternoController::class, 'salir']);
        Route::get('prospectos', [InteresadosController::class, 'listar']);
        Route::get('prospectos/{prospecto}', [InteresadosController::class, 'ver']);
        Route::patch('prospectos/{prospecto}', [InteresadosController::class, 'atender']);
        Route::get('sitio', [SitioController::class, 'listar']);
        Route::post('sitio', [SitioController::class, 'crear']);
        Route::get('sitio/{documento}', [SitioController::class, 'ver']);
        Route::patch('sitio/{documento}', [SitioController::class, 'guardar']);
        Route::post('sitio/{documento}/estado', [SitioController::class, 'cambiarEstado']);
    });
});
