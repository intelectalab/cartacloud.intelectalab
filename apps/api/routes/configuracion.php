<?php

use Core\Auth\Acceso\ExigirSesion;
use Illuminate\Support\Facades\Route;
use Pos\Api\Configuracion\AmbientesController;
use Pos\Api\Configuracion\CajasController;
use Pos\Api\Configuracion\HistorialController;
use Pos\Api\Configuracion\ImpresorasController;
use Pos\Api\Configuracion\ImpuestosController;
use Pos\Api\Configuracion\LocalesController;
use Pos\Api\Configuracion\MesasController;
use Pos\Api\Configuracion\PersonalizacionController;
use Pos\Api\Configuracion\SeccionesController;
use Pos\Api\ExigirPermiso;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Configuracion\Ambiente;
use Pos\Infrastructure\Configuracion\Caja;
use Pos\Infrastructure\Configuracion\Impresora;
use Pos\Infrastructure\Configuracion\Mesa;

foreach (['local', 'caja', 'ambiente', 'mesa', 'impresora'] as $parametro) {
    Route::pattern($parametro, '[1-9][0-9]{0,17}');
}

Route::middleware([ExigirSesion::class, ExigirPermiso::enEmpresa(Capacidad::ConfiguracionEditar)])->group(function (): void {
    Route::controller(LocalesController::class)->group(function (): void {
        Route::get('locales', 'listar');
        Route::get('locales/{local}', 'ver');
        Route::patch('locales/{local}', 'editar');
        Route::middleware('evitar-repetidos')->group(function (): void {
            Route::post('locales', 'crear');
            Route::post('locales/{local}/baja', 'archivar');
            Route::post('locales/{local}/alta', 'reactivar');
        });
    });

    Route::controller(SeccionesController::class)->group(function (): void {
        Route::get('suscripcion', 'verPlan');
        foreach (['empresa' => 'Empresa', 'alerta-precio' => 'AlertaDePrecio', 'ayuda' => 'Ayuda'] as $seccion => $nombre) {
            Route::get("configuracion/$seccion", "ver$nombre");
            Route::patch("configuracion/$seccion", "editar$nombre");
        }
    });

    Route::controller(PersonalizacionController::class)->group(function (): void {
        foreach (PersonalizacionController::SECCIONES as $seccion) {
            Route::get("personalizacion/$seccion", 'ver');
            Route::patch("personalizacion/$seccion", $seccion);
        }
    });

    Route::get('auditoria', HistorialController::class);
    Route::get('tasas-impuesto', [ImpuestosController::class, 'ver']);
    Route::post('configuracion/regimen', [ImpuestosController::class, 'registrar'])->middleware('evitar-repetidos');
});

Route::middleware(ExigirSesion::class)->controller(SeccionesController::class)->group(function (): void {
    foreach (['recargo' => 'Recargo', 'metas' => 'Metas', 'canales' => 'Canales'] as $seccion => $nombre) {
        Route::get("configuracion/$seccion", "ver$nombre")->middleware(ExigirPermiso::segunLocal(Capacidad::ConfiguracionEditar));
        Route::patch("configuracion/$seccion", "editar$nombre")->middleware(ExigirPermiso::enLocal(Capacidad::ConfiguracionEditar));
    }
});

Route::middleware(ExigirSesion::class)->group(function (): void {
    $configurar = Capacidad::ConfiguracionEditar;
    $enSuLocal = ExigirPermiso::enLocal($configurar);
    $maestros = [
        ['cajas', 'caja', CajasController::class, Caja::class, $enSuLocal],
        ['ambientes', 'ambiente', AmbientesController::class, Ambiente::class, $enSuLocal],
        ['mesas', 'mesa', MesasController::class, Mesa::class, ExigirPermiso::enRelacion($configurar, 'ambiente_id', Ambiente::class)],
        ['impresoras', 'impresora', ImpresorasController::class, Impresora::class, $enSuLocal],
    ];
    foreach ($maestros as [$ruta, $parametro, $controlador, $modelo, $alCrear]) {
        Route::controller($controlador)->group(function () use ($ruta, $parametro, $modelo, $alCrear, $configurar): void {
            $enRegistro = ExigirPermiso::enRegistro($configurar, $parametro, $modelo);
            Route::get($ruta, 'listar')->middleware(ExigirPermiso::segunLocal($configurar));
            Route::post($ruta, 'crear')->middleware([$alCrear, 'evitar-repetidos']);
            Route::get("$ruta/{{$parametro}}", 'ver')->middleware($enRegistro);
            Route::patch("$ruta/{{$parametro}}", 'editar')->middleware($enRegistro);
            Route::post("$ruta/{{$parametro}}/baja", 'archivar')->middleware([$enRegistro, 'evitar-repetidos']);
            Route::post("$ruta/{{$parametro}}/alta", 'reactivar')->middleware([$enRegistro, 'evitar-repetidos']);
        });
    }
});
