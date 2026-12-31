<?php

use Core\Auth\Acceso\ExigirSesion;
use Illuminate\Support\Facades\Route;
use Pos\Api\Carta\AgotadosController;
use Pos\Api\Carta\AreasController;
use Pos\Api\Carta\CategoriasController;
use Pos\Api\Carta\ModificadoresController;
use Pos\Api\Carta\PreciosController;
use Pos\Api\Carta\ProductosController;
use Pos\Api\ExigirPermiso;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Carta\Agotado;
use Pos\Infrastructure\Carta\Area;
use Pos\Infrastructure\Carta\ListaDePrecio;

foreach (['categoria', 'area', 'producto', 'grupo', 'modificador', 'lista', 'precio', 'agotado'] as $parametro) {
    Route::pattern($parametro, '[1-9][0-9]{0,17}');
}

Route::middleware([ExigirSesion::class, ExigirPermiso::enEmpresa(Capacidad::CatalogoEditar)])->group(function (): void {
    $maestro = function (string $ruta, string $parametro): void {
        Route::get($ruta, 'listar');
        Route::get("$ruta/{{$parametro}}", 'ver');
        Route::patch("$ruta/{{$parametro}}", 'editar');
        Route::middleware('evitar-repetidos')->group(function () use ($ruta, $parametro): void {
            Route::post($ruta, 'crear');
            Route::post("$ruta/{{$parametro}}/baja", 'archivar');
            Route::post("$ruta/{{$parametro}}/alta", 'reactivar');
        });
    };

    Route::controller(CategoriasController::class)->group(fn () => $maestro('categorias', 'categoria'));
    Route::controller(ProductosController::class)->group(function () use ($maestro): void {
        $maestro('productos', 'producto');
        Route::post('productos/{producto}/modificador-grupos', 'elegirGrupos')->middleware('evitar-repetidos');
    });
    Route::controller(ModificadoresController::class)->group(function () use ($maestro): void {
        $maestro('modificador-grupos', 'grupo');
        Route::patch('modificadores/{modificador}', 'editarOpcion');
        Route::middleware('evitar-repetidos')->group(function (): void {
            Route::post('modificador-grupos/{grupo}/modificadores', 'crearOpcion');
            Route::post('modificadores/{modificador}/baja', 'archivarOpcion');
            Route::post('modificadores/{modificador}/alta', 'reactivarOpcion');
        });
    });
});

Route::middleware(ExigirSesion::class)->group(function (): void {
    Route::controller(AreasController::class)->group(function (): void {
        $enSuLocal = ExigirPermiso::enRegistro(Capacidad::ConfiguracionEditar, 'area', Area::class);
        Route::get('areas-preparacion', 'listar')->middleware(ExigirPermiso::segunLocal(Capacidad::ConfiguracionEditar));
        Route::post('areas-preparacion', 'crear')->middleware([ExigirPermiso::enLocal(Capacidad::ConfiguracionEditar), 'evitar-repetidos']);
        Route::get('areas-preparacion/{area}', 'ver')->middleware($enSuLocal);
        Route::patch('areas-preparacion/{area}', 'editar')->middleware($enSuLocal);
        Route::post('areas-preparacion/{area}/baja', 'archivar')->middleware([$enSuLocal, 'evitar-repetidos']);
        Route::post('areas-preparacion/{area}/alta', 'reactivar')->middleware([$enSuLocal, 'evitar-repetidos']);
    });

    Route::controller(PreciosController::class)->group(function (): void {
        $enSuLista = ExigirPermiso::enRegistro(Capacidad::PrecioEditar, 'lista', ListaDePrecio::class);
        Route::get('listas-precio', 'listas')->middleware(ExigirPermiso::enEmpresa(Capacidad::PrecioEditar));
        Route::post('listas-precio', 'crearLista')->middleware([ExigirPermiso::segunLocal(Capacidad::PrecioEditar), 'evitar-repetidos']);
        Route::get('listas-precio/{lista}', 'verLista')->middleware($enSuLista);
        Route::patch('listas-precio/{lista}', 'editarLista')->middleware($enSuLista);
        Route::get('listas-precio/{lista}/precios', 'listar')->middleware($enSuLista);
        Route::post('listas-precio/{lista}/precios', 'crear')->middleware([$enSuLista, 'evitar-repetidos']);
        Route::post('precios/{precio}/anulacion', 'anular')->middleware([ExigirPermiso::enEmpresa(Capacidad::PrecioEditar), 'evitar-repetidos']);
    });

    Route::controller(AgotadosController::class)->group(function (): void {
        Route::get('agotados', 'listar')->middleware(ExigirPermiso::segunLocal(Capacidad::AgotadoMarcar));
        Route::post('agotados', 'marcar')->middleware([ExigirPermiso::enLocal(Capacidad::AgotadoMarcar), 'evitar-repetidos']);
        Route::post('agotados/{agotado}/retiro', 'retirar')->middleware([ExigirPermiso::enRegistro(Capacidad::AgotadoMarcar, 'agotado', Agotado::class), 'evitar-repetidos']);
    });
});
