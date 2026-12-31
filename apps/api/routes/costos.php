<?php

use Core\Auth\Acceso\ExigirSesion;
use Illuminate\Support\Facades\Route;
use Pos\Api\Costeo\ComprasController;
use Pos\Api\Costeo\ConteosController;
use Pos\Api\Costeo\ExistenciasController;
use Pos\Api\Costeo\InsumosController;
use Pos\Api\Costeo\MargenController;
use Pos\Api\Costeo\MermasController;
use Pos\Api\Costeo\ProduccionesController;
use Pos\Api\Costeo\ProveedoresController;
use Pos\Api\Costeo\RecetasController;
use Pos\Api\ExigirPermiso;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Costeo\Conteo;
use Pos\Infrastructure\Costeo\Recepcion;

foreach (['insumo', 'proveedor', 'recepcion', 'conteo'] as $parametro) {
    Route::pattern($parametro, '[1-9][0-9]{0,17}');
}

Route::middleware(ExigirSesion::class)->group(function (): void {
    $maestros = [
        ['insumos', 'insumo', InsumosController::class, Capacidad::RecetaEditar, [
            Capacidad::RecetaVer, Capacidad::RecetaEditar, Capacidad::InventarioMover, Capacidad::InventarioContar, Capacidad::CompraRegistrar,
        ]],
        ['proveedores', 'proveedor', ProveedoresController::class, Capacidad::CompraRegistrar, [Capacidad::CompraRegistrar]],
    ];
    foreach ($maestros as [$ruta, $parametro, $controlador, $cambiar, $ver]) {
        Route::controller($controlador)->group(function () use ($ruta, $parametro, $cambiar, $ver): void {
            Route::middleware(ExigirPermiso::enAlgunLugar(...$ver))->group(function () use ($ruta, $parametro): void {
                Route::get($ruta, 'listar');
                Route::get("$ruta/{{$parametro}}", 'ver');
            });
            Route::middleware(ExigirPermiso::enEmpresa($cambiar))->group(function () use ($ruta, $parametro): void {
                Route::patch("$ruta/{{$parametro}}", 'editar');
                Route::middleware('evitar-repetidos')->group(function () use ($ruta, $parametro): void {
                    Route::post($ruta, 'crear');
                    Route::post("$ruta/{{$parametro}}/baja", 'archivar');
                    Route::post("$ruta/{{$parametro}}/alta", 'reactivar');
                });
            });
        });
    }
    Route::get('alergenos', [InsumosController::class, 'alergenos'])->middleware(ExigirPermiso::enAlgunLugar(Capacidad::RecetaVer, Capacidad::RecetaEditar));

    Route::controller(RecetasController::class)->group(function (): void {
        foreach (['productos/{producto}' => 'DePlato', 'insumos/{insumo}' => 'DePreparacion'] as $ruta => $de) {
            Route::get("$ruta/receta", "ver$de")->middleware(ExigirPermiso::segunLocal(Capacidad::RecetaVer));
            Route::get("$ruta/receta/versiones", "versiones$de")->middleware(ExigirPermiso::segunLocal(Capacidad::RecetaVer));
            Route::post("$ruta/receta", "guardar$de")->middleware([ExigirPermiso::enEmpresa(Capacidad::RecetaEditar), 'evitar-repetidos']);
        }
    });

    $mover = ExigirPermiso::enLocal(Capacidad::InventarioMover);
    Route::controller(ExistenciasController::class)->middleware($mover)->group(function (): void {
        Route::get('existencias', 'listar');
        Route::get('reportes/existencias', 'resumen');
        Route::get('insumos/{insumo}/kardex', 'kardex');
    });
    foreach (['mermas' => MermasController::class, 'producciones' => ProduccionesController::class] as $ruta => $controlador) {
        Route::get($ruta, [$controlador, 'listar'])->middleware($mover);
        Route::post($ruta, [$controlador, 'registrar'])->middleware([$mover, 'evitar-repetidos']);
    }
    Route::get('reportes/mermas', [MermasController::class, 'resumen'])->middleware($mover);

    Route::controller(ComprasController::class)->group(function (): void {
        $comprar = ExigirPermiso::enLocal(Capacidad::CompraRegistrar);
        Route::get('recepciones', 'listar')->middleware($comprar);
        Route::post('recepciones', 'registrar')->middleware([$comprar, 'evitar-repetidos']);
        Route::get('recepciones/{recepcion}', 'ver')->middleware(ExigirPermiso::enRegistro(Capacidad::CompraRegistrar, 'recepcion', Recepcion::class));
    });

    Route::controller(ConteosController::class)->group(function (): void {
        $contar = ExigirPermiso::enLocal(Capacidad::InventarioContar);
        $enSuConteo = ExigirPermiso::enRegistro(Capacidad::InventarioContar, 'conteo', Conteo::class);
        Route::get('conteos', 'listar')->middleware($contar);
        Route::post('conteos', 'abrir')->middleware([$contar, 'evitar-repetidos']);
        Route::get('conteos/{conteo}', 'ver')->middleware($enSuConteo);
        foreach (['anotaciones' => 'anotar', 'declaracion' => 'declarar', 'cierre' => 'cerrar'] as $ruta => $accion) {
            Route::post("conteos/{conteo}/$ruta", $accion)->middleware([$enSuConteo, 'evitar-repetidos']);
        }
    });

    Route::controller(MargenController::class)->group(function (): void {
        Route::get('reportes/margen-carta', 'carta')->middleware(ExigirPermiso::enLocal(Capacidad::RecetaVerCosto));
        Route::get('reportes/ingenieria-menu', 'menu')->middleware(ExigirPermiso::enLocal(Capacidad::ReporteFinanciero));
    });
});
