<?php

use Pos\Domain\Costeo\AlertaDePrecio;
use Pos\Domain\Costeo\ConceptoDeVenta;
use Pos\Domain\Costeo\ImporteDeVenta;
use Pos\Domain\Costeo\Margen;
use Pos\Domain\Costeo\PlatoAfectado;
use Pos\Domain\Costeo\VentaNeta;
use Tests\Costeo\RechazosDeCosteo;

it('calcula contribución y margen sobre el valor sin IGV', function (int $valorCent, int $costoMc, int $contribucionMc, int $contribucionCent, ?int $margenBp) {
    $margen = Margen::calcular($valorCent, $costoMc);

    expect([$margen->contribucionMc, $margen->contribucionCent, $margen->margenBp])->toBe([$contribucionMc, $contribucionCent, $margenBp]);
})->with([
    'plato de S/ 25.00 que cuesta S/ 4.20' => [2500, 420168, 2079832, 2080, 8319],
    'plato que pierde un tercio' => [300, 400000, -100000, -100, -3333],
    'cortesía: su costo sigue contando' => [0, 420168, -420168, -420, null],
]);

it('rechaza márgenes con importes negativos', function () {
    expect(RechazosDeCosteo::de(fn () => Margen::calcular(-1, 0)))->toBe('importe_negativo')
        ->and(RechazosDeCosteo::de(fn () => Margen::calcular(0, -1)))->toBe('importe_negativo');
});

it('avisa solo si el precio sube más que el umbral', function (?int $anterior, int $nuevo, ?int $variacion, bool $avisa) {
    $alerta = AlertaDePrecio::comparar($anterior, $nuevo);

    expect([$alerta->variacionBp, $alerta->superaUmbral])->toBe([$variacion, $avisa]);
})->with([
    'sube exactamente 10%' => [1850, 2035, 1000, false],
    'sube un céntimo más' => [1850, 2036, 1005, true],
    'supera el umbral aunque el porcentaje redondeado sea 10%' => [30000, 33001, 1000, true],
    'baja' => [1850, 1700, -811, false],
    'primera recepción' => [null, 1850, null, false],
    'la anterior no tuvo costo' => [0, 1850, null, false],
]);

it('usa el umbral del cliente', function () {
    expect(AlertaDePrecio::comparar(1000, 1060, 500)->superaUmbral)->toBeTrue()
        ->and(AlertaDePrecio::comparar(1000, 1060, 600)->superaUmbral)->toBeFalse()
        ->and(RechazosDeCosteo::de(fn () => AlertaDePrecio::comparar(1000, 1060, -1)))->toBe('umbral_invalido')
        ->and(RechazosDeCosteo::de(fn () => AlertaDePrecio::comparar(-1, 1060)))->toBe('importe_negativo');
});

it('lista los platos cuyo margen cae', function () {
    $caen = AlertaDePrecio::platosCuyoMargenCae([
        new PlatoAfectado(10, 2500, 420168, 500000),
        new PlatoAfectado(11, 2000, 600000, 600000),
        new PlatoAfectado(12, 2000, 600000, 590000),
        new PlatoAfectado(13, 1000, 300000, 300001),
    ]);

    expect(array_map(fn ($plato) => [$plato->productoId, $plato->antes->margenBp, $plato->despues->margenBp], $caen))
        ->toBe([[10, 8319, 8000], [13, 7000, 7000]]);
});

it('la venta neta solo cuenta el consumo sin IGV', function () {
    expect(VentaNeta::calcular([
        new ImporteDeVenta(ConceptoDeVenta::Consumo, 2210, 210),
        new ImporteDeVenta(ConceptoDeVenta::Consumo, 1500, 0),
        new ImporteDeVenta(ConceptoDeVenta::Consumo, 0, 0),
        new ImporteDeVenta(ConceptoDeVenta::Recargo, 371, 0),
        new ImporteDeVenta(ConceptoDeVenta::Propina, 500, 0),
        new ImporteDeVenta(ConceptoDeVenta::Icbper, 50, 0),
        new ImporteDeVenta(ConceptoDeVenta::TarjetaDeRegalo, 10000, 0),
        new ImporteDeVenta(ConceptoDeVenta::Envio, 800, 76),
    ]))->toBe(3500)
        ->and(VentaNeta::calcular([]))->toBe(0);
});

it('rechaza importes de venta inválidos', function (int $total, int $igv, string $motivo) {
    expect(RechazosDeCosteo::de(fn () => new ImporteDeVenta(ConceptoDeVenta::Consumo, $total, $igv)))->toBe($motivo);
})->with([
    'total negativo' => [-1, 0, 'importe_negativo'],
    'IGV negativo' => [100, -1, 'importe_negativo'],
    'IGV mayor al total' => [100, 101, 'igv_invalido'],
]);
