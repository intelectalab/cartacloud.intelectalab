<?php

use Pos\Domain\Costeo\Ingrediente;
use Pos\Domain\Costeo\LibroDeCostos;
use Pos\Domain\Costeo\LineaDeReceta;
use Pos\Domain\Costeo\RecetaVigente;
use Tests\Costeo\Ids;

function libroDeCostos(array $promedios): LibroDeCostos
{
    return new LibroDeCostos($promedios, [
        Ids::SALSA => new RecetaVigente(9, [new Ingrediente(Ids::TOMATE, 2000000, 8000), new Ingrediente(Ids::AJO, 100000, 10000)], 1500000),
    ]);
}

function polloConSalsa(): RecetaVigente
{
    return new RecetaVigente(1, [new Ingrediente(Ids::POLLO, 200000, 7700), new Ingrediente(Ids::ARROZ, 150000, 10000), new Ingrediente(Ids::SALSA, 60000, 10000)]);
}

it('sin producción registrada toma el costo de la receta de la salsa', function () {
    $plato = libroDeCostos([Ids::POLLO => 1200, Ids::ARROZ => 450, Ids::TOMATE => 350, Ids::AJO => 1500])->costear(polloConSalsa());

    expect($plato->receta->costoMc)->toBe(420168)
        ->and($plato->sinCosto)->toBe([]);
});

it('con producción registrada usa su costo promedio', function () {
    $plato = libroDeCostos([Ids::POLLO => 1200, Ids::ARROZ => 450, Ids::TOMATE => 350, Ids::AJO => 1500, Ids::SALSA => 700])->costear(polloConSalsa());

    expect($plato->receta->costoMc)->toBe(311688 + 67500 + 42000);
});

it('señala los insumos que todavía no tienen costo', function () {
    $plato = libroDeCostos([Ids::POLLO => 1200, Ids::TOMATE => 350])->costear(polloConSalsa());

    expect($plato->sinCosto)->toBe([Ids::ARROZ, Ids::AJO])
        ->and($plato->receta->lineas[1]->costoMc)->toBe(0);
});

it('calcula con un precio nuevo del insumo, también dentro de la salsa', function () {
    $libro = libroDeCostos([Ids::POLLO => 1200, Ids::ARROZ => 450, Ids::TOMATE => 350, Ids::AJO => 1500, Ids::SALSA => 683]);
    $costoCon = fn (int $insumo, int $costo) => $libro->con($insumo, $costo)->costear(polloConSalsa())->receta->costoMc;

    expect($costoCon(Ids::POLLO, 1500))->toBe(389610 + 67500 + 40980)
        ->and($costoCon(Ids::TOMATE, 700))->toBe(311688 + 67500 + 76020)
        ->and($libro->usa(polloConSalsa(), Ids::TOMATE))->toBeTrue()
        ->and($libro->usa(polloConSalsa(), 99))->toBeFalse();
});

it('multiplica la receta por las tandas producidas', function () {
    $linea = new LineaDeReceta(Ids::TOMATE, false, 2000000, 8000, 350);

    expect($linea->porTandas(1500)->cantidadNetaMil)->toBe(3000000)
        ->and($linea->porTandas(1500)->rendimientoBp)->toBe(8000);
});
