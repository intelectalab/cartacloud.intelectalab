<?php

use Pos\Domain\Costeo\CosteoDeReceta;
use Pos\Domain\Costeo\LineaDeReceta;
use Tests\Costeo\Ids;
use Tests\Costeo\RechazosDeCosteo;

function lineaDeReceta(array $cambio = []): LineaDeReceta
{
    return new LineaDeReceta(...[
        'insumoId' => Ids::POLLO, 'esPreparacion' => false, 'cantidadNetaMil' => 200000,
        'rendimientoBp' => 10000, 'costoUnitMc' => 1200, ...$cambio,
    ]);
}

function salsaCosteada(): int
{
    return CosteoDeReceta::dePreparacion([
        new LineaDeReceta(Ids::TOMATE, false, 2000000, 8000, 350),
        new LineaDeReceta(Ids::AJO, false, 100000, 10000, 1500),
    ], 1500000)->costoUnitMc;
}

it('descarga y cuesta la cantidad bruta', function (int $neta, int $rendimiento, int $costo, int $bruta, int $costoLinea) {
    $receta = CosteoDeReceta::dePlato([lineaDeReceta(['cantidadNetaMil' => $neta, 'rendimientoBp' => $rendimiento, 'costoUnitMc' => $costo])]);

    expect([$receta->lineas[0]->cantidadBrutaMil, $receta->lineas[0]->costoMc, $receta->costoMc])->toBe([$bruta, $costoLinea, $costoLinea]);
})->with([
    '200 g de pollo al 77% son 259.740 g' => [200000, 7700, 1200, 259740, 311688],
    'sin pérdida' => [150000, 10000, 450, 150000, 67500],
    'al 80%' => [2000000, 8000, 350, 2500000, 875000],
    'redondea la cantidad hacia arriba' => [1, 6000, 1000, 2, 2],
]);

it('cuesta la preparación por unidad producida', function () {
    $salsa = CosteoDeReceta::dePreparacion([
        new LineaDeReceta(Ids::TOMATE, false, 2000000, 8000, 350),
        new LineaDeReceta(Ids::AJO, false, 100000, 10000, 1500),
    ], 1500000);

    expect($salsa->receta->costoMc)->toBe(1025000)
        ->and($salsa->costoUnitMc)->toBe(683);
});

it('suma insumos y una preparación en el plato', function () {
    $plato = CosteoDeReceta::dePlato([
        lineaDeReceta(['rendimientoBp' => 7700]),
        new LineaDeReceta(Ids::ARROZ, false, 150000, 10000, 450),
        new LineaDeReceta(Ids::SALSA, true, 60000, 10000, salsaCosteada()),
    ]);

    expect(array_map(fn ($linea) => [$linea->insumoId, $linea->costoMc], $plato->lineas))
        ->toBe([[Ids::POLLO, 311688], [Ids::ARROZ, 67500], [Ids::SALSA, 40980]])
        ->and($plato->costoMc)->toBe(420168)
        ->and($plato->costoCent)->toBe(420);
});

it('no admite una preparación dentro de otra', function () {
    expect(RechazosDeCosteo::de(fn () => CosteoDeReceta::dePreparacion([
        new LineaDeReceta(Ids::TOMATE, false, 1000, 10000, 350),
        new LineaDeReceta(Ids::SALSA, true, 1000, 10000, 683),
    ], 1000)))->toBe('preparacion_dentro_de_preparacion');
});

it('rechaza recetas inválidas', function (array $cambio, string $motivo) {
    expect(RechazosDeCosteo::de(fn () => CosteoDeReceta::dePlato([lineaDeReceta($cambio)])))->toBe($motivo);
})->with([
    'cantidad cero' => [['cantidadNetaMil' => 0], 'cantidad_invalida'],
    'rendimiento cero' => [['rendimientoBp' => 0], 'rendimiento_invalido'],
    'rendimiento mayor al 100%' => [['rendimientoBp' => 10001], 'rendimiento_invalido'],
    'costo negativo' => [['costoUnitMc' => -1], 'importe_negativo'],
]);

it('rechaza recetas sin líneas o sin producción', function () {
    expect(RechazosDeCosteo::de(fn () => CosteoDeReceta::dePlato([])))->toBe('sin_lineas')
        ->and(RechazosDeCosteo::de(fn () => CosteoDeReceta::dePreparacion([lineaDeReceta()], 0)))->toBe('rendimiento_invalido');
});
