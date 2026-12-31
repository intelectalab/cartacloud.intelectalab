<?php

use Core\Auth\Acceso\ExigirSesion;
use Core\Auth\Interno\EquipoController;
use Core\Auth\Interno\ExigirOperador;
use Illuminate\Support\Facades\Route;
use Pos\Api\ExigirPermiso;
use Pos\Api\Interno\CorreoController;
use Pos\Api\Interno\EmpresasController;
use Pos\Api\Interno\FeriadosController;
use Pos\Api\Interno\InteligenciaController;
use Pos\Api\Interno\VigilanciaController;
use Pos\Api\Pronostico\PronosticoController;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Pronostico\AnomaliaGuardada;

foreach (['empresa', 'alerta', 'operador', 'anomalia'] as $parametro) {
    Route::pattern($parametro, '[1-9][0-9]{0,17}');
}
Route::pattern('fecha', '\d{4}-\d{2}-\d{2}');

Route::prefix('backoffice')->middleware(ExigirOperador::class)->group(function (): void {
    Route::controller(EmpresasController::class)->group(function (): void {
        Route::get('empresas', 'listar');
        Route::post('empresas', 'crear');
        Route::get('empresas/{empresa}', 'ver');
        Route::post('empresas/{empresa}/suscripcion', 'cambiarSuscripcion');
        Route::post('empresas/{empresa}/enlace', 'enlazarDueno');
        Route::post('empresas/{empresa}/exportacion', 'exportar');
    });
    Route::controller(VigilanciaController::class)->group(function (): void {
        Route::get('numeros', 'numeros');
        Route::get('alertas', 'alertas');
        Route::post('alertas/revision', 'revisar');
        Route::post('alertas/{alerta}/atencion', 'atender');
    });
    Route::controller(CorreoController::class)->group(function (): void {
        Route::get('correo', 'ver');
        Route::get('correo/envios', 'envios');
        Route::post('correo/conexion', 'conectar');
        Route::post('correo/apagado', 'apagar');
    });
    Route::controller(FeriadosController::class)->group(function (): void {
        Route::get('feriados', 'listar');
        Route::post('feriados', 'agregar');
        Route::patch('feriados/{fecha}', 'editar');
        Route::post('feriados/{fecha}/retiro', 'retirar');
    });
    Route::controller(EquipoController::class)->group(function (): void {
        Route::get('equipo', 'listar');
        Route::post('equipo', 'invitar');
        Route::post('equipo/{operador}/enlace', 'enlazar');
        Route::post('equipo/{operador}/suspension', 'suspender');
        Route::post('equipo/{operador}/reactivacion', 'reactivar');
    });
    Route::controller(InteligenciaController::class)->group(function (): void {
        Route::get('ia', 'ver');
        Route::post('ia/clave', 'guardarClave');
        Route::post('ia/topes', 'cambiarTope');
    });
});

Route::middleware(ExigirSesion::class)->controller(PronosticoController::class)->group(function (): void {
    Route::get('pronostico', 'pronostico')->middleware(ExigirPermiso::enLocal(Capacidad::ReporteFinanciero));
    Route::get('personal/dotacion', 'dotacion')->middleware(ExigirPermiso::enLocal(Capacidad::PersonalProgramar));
    Route::get('anomalias', 'anomalias')->middleware(ExigirPermiso::enLocal(Capacidad::ReporteFinanciero));
    Route::post('anomalias/{anomalia}/vista', 'marcarVista')
        ->middleware([ExigirPermiso::enRegistro(Capacidad::ReporteFinanciero, 'anomalia', AnomaliaGuardada::class), 'evitar-repetidos']);
    Route::get('resumen-diario', 'resumen')->middleware(ExigirPermiso::enEmpresa(Capacidad::ReporteFinanciero));
});
