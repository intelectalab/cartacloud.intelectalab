<?php

use Pos\Domain\Costeo\Cuadrante;
use Pos\Domain\Costeo\Fraccion;
use Pos\Domain\Costeo\IngenieriaDeMenu;
use Pos\Domain\Costeo\MenuClasificado;
use Pos\Domain\Costeo\PlatoClasificado;
use Pos\Domain\Costeo\PlatoVendido;
use Tests\Costeo\RechazosDeCosteo;

const LOMO = 1;
const CHAUFA = 2;
const CEVICHE = 3;
const TALLARIN = 4;
const GASEOSA = 5;
const FONDOS = 7;
const BEBIDAS = 8;

function fondos(): array
{
    return [
        new PlatoVendido(LOMO, FONDOS, 100000, 300000, 120000),
        new PlatoVendido(CHAUFA, FONDOS, 150000, 300000, 150000),
        new PlatoVendido(CEVICHE, FONDOS, 20000, 80000, 30000),
        new PlatoVendido(TALLARIN, FONDOS, 30000, 54000, 27000),
    ];
}

function cuadrantes(MenuClasificado $menu): array
{
    return array_map(fn (PlatoClasificado $plato) => $plato->cuadrante, $menu->platos);
}

function idsDe(array $platos): array
{
    return array_map(fn (PlatoClasificado $plato) => $plato->productoId, $platos);
}

it('clasifica los cuatro cuadrantes con umbrales de la carta', function () {
    $menu = IngenieriaDeMenu::clasificar(fondos());

    expect($menu->contribucionMediaCent)->toBe(1357)
        ->and($menu->popularidadMinimaMil)->toBe(52500)
        ->and(cuadrantes($menu))->toBe([Cuadrante::Estrella, Cuadrante::CaballoDeBatalla, Cuadrante::Rompecabezas, Cuadrante::Perro])
        ->and(array_map(fn ($plato) => $plato->contribucionUnitCent, $menu->platos))->toBe([1800, 1000, 2500, 900])
        ->and(array_map(fn ($plato) => $plato->contribucionTotalCent, $menu->platos))->toBe([180000, 150000, 50000, 27000]);
});

it('usa el factor de popularidad del cliente', function () {
    $menu = IngenieriaDeMenu::clasificar(fondos(), 3000);

    expect($menu->popularidadMinimaMil)->toBe(22500)
        ->and(cuadrantes($menu)[3])->toBe(Cuadrante::CaballoDeBatalla)
        ->and(cuadrantes($menu)[2])->toBe(Cuadrante::Rompecabezas)
        ->and(RechazosDeCosteo::de(fn () => IngenieriaDeMenu::clasificar(fondos(), 0)))->toBe('umbral_invalido');
});

it('cuenta como alto lo que está justo en el umbral', function () {
    $iguales = [new PlatoVendido(LOMO, FONDOS, 10000, 20000, 10000), new PlatoVendido(CHAUFA, FONDOS, 10000, 20000, 10000)];

    expect(cuadrantes(IngenieriaDeMenu::clasificar($iguales, 10000)))->toBe([Cuadrante::Estrella, Cuadrante::Estrella]);
});

it('cuenta lo que no se vendió pero no lo clasifica', function () {
    $menu = IngenieriaDeMenu::clasificar([...fondos(), new PlatoVendido(GASEOSA, FONDOS, 0, 0, 0)]);

    expect($menu->popularidadMinimaMil)->toBe(42000)
        ->and($menu->platos[4]->cuadrante)->toBeNull()
        ->and($menu->platos[4]->contribucionUnitCent)->toBeNull();
});

it('no compara un plato consigo mismo', function (array $otros) {
    $menu = IngenieriaDeMenu::clasificar([new PlatoVendido(LOMO, FONDOS, 10000, 20000, 10000), ...$otros]);

    expect($menu->platos[0]->cuadrante)->toBeNull()
        ->and($menu->platos[0]->contribucionUnitCent)->toBe(1000);
})->with([
    'único plato' => [[]],
    'único plato vendido' => [[new PlatoVendido(CHAUFA, FONDOS, 0, 0, 0)]],
]);

it('acepta un periodo sin ventas', function () {
    $menu = IngenieriaDeMenu::clasificar([new PlatoVendido(LOMO, FONDOS, 0, 0, 0)]);

    expect([$menu->contribucionMediaCent, $menu->popularidadMinimaMil, $menu->platos[0]->cuadrante])->toBe([null, null, null])
        ->and(IngenieriaDeMenu::clasificar([])->platos)->toBe([]);
});

it('compara cada categoría consigo misma', function () {
    $gaseosa = new PlatoVendido(GASEOSA, BEBIDAS, 500000, 200000, 100000);
    $menus = IngenieriaDeMenu::porCategoria([$gaseosa, ...fondos()]);

    expect(array_keys($menus))->toBe([BEBIDAS, FONDOS])
        ->and($menus[BEBIDAS]->contribucionMediaCent)->toBe(200)
        ->and($menus[FONDOS])->toEqual(IngenieriaDeMenu::clasificar(fondos()))
        ->and(IngenieriaDeMenu::clasificar([$gaseosa, ...fondos()])->contribucionMediaCent)->toBe(634);
});

it('ordena por unidad y por total', function () {
    $menu = IngenieriaDeMenu::clasificar([new PlatoVendido(GASEOSA, BEBIDAS, 0, 0, 0), ...fondos()]);

    expect(idsDe($menu->porContribucionUnitaria()))->toBe([CEVICHE, LOMO, CHAUFA, TALLARIN, GASEOSA])
        ->and(idsDe($menu->porContribucionTotal()))->toBe([LOMO, CHAUFA, CEVICHE, TALLARIN, GASEOSA]);
});

it('clasifica un plato que pierde dinero', function () {
    $menu = IngenieriaDeMenu::clasificar([
        new PlatoVendido(LOMO, FONDOS, 10000, 10000, 13005),
        new PlatoVendido(CHAUFA, FONDOS, 10000, 10000, 12000),
    ]);

    expect($menu->platos[0]->contribucionUnitCent)->toBe(-301)
        ->and($menu->contribucionMediaCent)->toBe(-250)
        ->and(cuadrantes($menu))->toBe([Cuadrante::CaballoDeBatalla, Cuadrante::Estrella]);
});

it('distingue un céntimo en volúmenes grandes', function () {
    $menu = IngenieriaDeMenu::clasificar([
        new PlatoVendido(LOMO, FONDOS, 2000000000, 5000000001, 2000000000),
        new PlatoVendido(CHAUFA, FONDOS, 2000000000, 5000000000, 2000000000),
    ]);

    expect(cuadrantes($menu))->toBe([Cuadrante::Estrella, Cuadrante::CaballoDeBatalla])
        ->and(idsDe($menu->porContribucionUnitaria()))->toBe([LOMO, CHAUFA]);
});

it('compara fracciones sin perder exactitud', function (array $izquierda, array $derecha, int $orden) {
    expect(Fraccion::comparar(...$izquierda, ...$derecha))->toBe($orden)
        ->and(Fraccion::comparar(...$derecha, ...$izquierda))->toBe(-$orden);
})->with([
    'iguales' => [[1, 2], [2, 4], 0],
    'menor' => [[1, 3], [1, 2], -1],
    'enteros' => [[6, 2], [2, 1], 1],
    'negativas' => [[-1, 2], [-1, 3], -1],
    'negativa y cero' => [[-1, 1000], [0, 7], -1],
    'enormes' => [[9007199254740990, 9007199254740991], [9007199254740989, 9007199254740990], 1],
]);

it('rechaza platos inválidos', function (int $unidades, int $venta, int $costo, string $motivo) {
    expect(RechazosDeCosteo::de(fn () => new PlatoVendido(LOMO, FONDOS, $unidades, $venta, $costo)))->toBe($motivo);
})->with([
    'unidades negativas' => [-1, 0, 0, 'cantidad_invalida'],
    'venta negativa' => [1000, -1, 0, 'importe_negativo'],
    'costo negativo' => [1000, 0, -1, 'importe_negativo'],
    'venta sin unidades' => [0, 100, 0, 'importe_sin_unidades'],
    'costo sin unidades' => [0, 0, 100, 'importe_sin_unidades'],
]);
