<?php

use Pos\Domain\Calculo\CalculoInvalido;
use Pos\Domain\Costeo\CausaDeMerma;
use Pos\Domain\Costeo\CompraDeInsumo;
use Pos\Domain\Costeo\ComprobanteDeCompra;
use Pos\Domain\Costeo\ConteoFisico;
use Pos\Domain\Costeo\CosteoDeMerma;
use Pos\Domain\Costeo\CostoPromedio;
use Pos\Domain\Costeo\Existencia;
use Pos\Domain\Costeo\TipoDeMovimientoDeStock;
use Pos\Domain\Costeo\UnidadDeCompra;
use Tests\Costeo\RechazosDeCosteo;

it('convierte la compra a unidad de consumo', function (int $factor, int $compraMil, int $precioCent, int $cantidadMil, int $costoMc) {
    $unidad = new UnidadDeCompra($factor);

    expect($unidad->cantidadDeConsumoMil($compraMil))->toBe($cantidadMil)
        ->and($unidad->costoDeConsumoMc($precioCent))->toBe($costoMc);
})->with([
    '2.5 kg de pollo a S/ 18.50 el kilo, en gramos' => [1000, 2500, 1850, 2500000, 1850],
    'caja de 12 botellas a S/ 30.00' => [12, 2000, 3000, 24000, 250000],
    'paquete de 3 a S/ 10.00 redondea hacia abajo' => [3, 1000, 1000, 3000, 333333],
    'paquete de 3 a S/ 20.00 redondea hacia arriba' => [3, 1000, 2000, 3000, 666667],
    'misma unidad de compra y consumo' => [1, 4000, 150, 4000, 150000],
]);

it('rechaza conversiones inválidas', function () {
    expect(RechazosDeCosteo::de(fn () => new UnidadDeCompra(0)))->toBe('factor_invalido')
        ->and(RechazosDeCosteo::de(fn () => new UnidadDeCompra(1000)->cantidadDeConsumoMil(0)))->toBe('cantidad_invalida')
        ->and(RechazosDeCosteo::de(fn () => new UnidadDeCompra(1000)->costoDeConsumoMc(-1)))->toBe('importe_negativo');
});

it('promedia el costo según las cantidades', function (int $stockMil, int $costoMc, int $entradaMil, int $costoEntradaMc, int $nuevoStock, int $nuevoCosto) {
    expect(CostoPromedio::alEntrar(new Existencia($stockMil, $costoMc), $entradaMil, $costoEntradaMc))
        ->toEqual(new Existencia($nuevoStock, $nuevoCosto));
})->with([
    '5 kg a 1850 más 10 kg a 2000 dan 1950' => [5000000, 1850, 10000000, 2000, 15000000, 1950],
    '100.33 baja a 100' => [2000000, 100, 1000000, 101, 3000000, 100],
    '100.50 sube a 101' => [1000000, 100, 1000000, 101, 2000000, 101],
    'stock en cero toma el costo de la entrada' => [0, 1850, 1000000, 2000, 1000000, 2000],
    'stock negativo toma el costo de la entrada' => [-500000, 1850, 2000000, 2000, 1500000, 2000],
    'stock que sigue negativo también lo toma' => [-3000000, 1850, 1000000, 2000, -2000000, 2000],
    'una bonificación sin costo baja el promedio' => [3000000, 2000, 1000000, 0, 4000000, 1500],
]);

it('rechaza entradas inválidas', function () {
    expect(RechazosDeCosteo::de(fn () => CostoPromedio::alEntrar(new Existencia(1000, 10), 0, 10)))->toBe('cantidad_invalida')
        ->and(RechazosDeCosteo::de(fn () => CostoPromedio::alEntrar(new Existencia(1000, 10), 1000, -1)))->toBe('importe_negativo')
        ->and(RechazosDeCosteo::de(fn () => new Existencia(-1000, -1)))->toBe('importe_negativo')
        ->and(fn () => CostoPromedio::alEntrar(new Existencia(9007199254740991, 2), 1, 1))
        ->toThrow(CalculoInvalido::class, 'fuera_de_rango');
});

it('calcula la diferencia del conteo', function (int $contado, int $teorico, int $costoMc, int $diferencia, int $valorMc, int $valorCent) {
    $resultado = ConteoFisico::comparar($contado, $teorico, $costoMc);

    expect([$resultado->cantidadMil, $resultado->valorMc, $resultado->valorCent])->toBe([$diferencia, $valorMc, $valorCent]);
})->with([
    'faltan 250 g a 1950' => [4950000, 5200000, 1950, -250000, -487500, -488],
    'sobran 250 g a 1950' => [5200000, 4950000, 1950, 250000, 487500, 488],
    'el teórico era negativo' => [100000, -300000, 1000, 400000, 400000, 400],
    'no queda nada' => [0, 300000, 1000, -300000, -300000, -300],
    'coincide' => [5200000, 5200000, 1950, 0, 0, 0],
]);

it('asienta el ajuste con su causa', function () {
    $ajuste = ConteoFisico::ajustar(ConteoFisico::comparar(4950000, 5200000, 1950), ' Derrame ');

    expect([$ajuste?->cantidadMil, $ajuste?->costoUnitMc, $ajuste?->causa])->toBe([-250000, 1950, 'Derrame'])
        ->and(ConteoFisico::ajustar(ConteoFisico::comparar(5000, 5000, 1950), ''))->toBeNull();
});

it('rechaza conteos inválidos', function () {
    expect(RechazosDeCosteo::de(fn () => ConteoFisico::comparar(-1, 0, 1950)))->toBe('cantidad_invalida')
        ->and(RechazosDeCosteo::de(fn () => ConteoFisico::comparar(0, 0, -1)))->toBe('importe_negativo')
        ->and(RechazosDeCosteo::de(fn () => ConteoFisico::ajustar(ConteoFisico::comparar(1, 2, 1950), '  ')))->toBe('causa_requerida');
});

it('valoriza las mermas', function () {
    expect(CosteoDeMerma::deAlmacen(500000, 1950, CausaDeMerma::Vencimiento, null))->toBe(975)
        ->and(CosteoDeMerma::deServicio(1000, 420168, '0198f0aa-0000-7000-8000-000000000001'))->toBe(420);
});

it('rechaza mermas inválidas', function () {
    expect(RechazosDeCosteo::de(fn () => CosteoDeMerma::deAlmacen(500, 1950, CausaDeMerma::Otro, ' ')))->toBe('detalle_requerido')
        ->and(RechazosDeCosteo::de(fn () => CosteoDeMerma::deAlmacen(0, 1950, CausaDeMerma::Robo, null)))->toBe('cantidad_invalida')
        ->and(RechazosDeCosteo::de(fn () => CosteoDeMerma::deServicio(1000, 1950, ' ')))->toBe('anulacion_requerida')
        ->and(RechazosDeCosteo::de(fn () => CosteoDeMerma::deServicio(1000, -1, 'x')))->toBe('importe_negativo');
});

it('guarda el costo de la compra según su crédito fiscal', function (ComprobanteDeCompra $comprobante, int $igv, ?bool $elegido, bool $daCredito, int $costo) {
    $compra = CompraDeInsumo::registrar($comprobante, 11800, $igv, $elegido);

    expect([$compra->daCreditoFiscal, $compra->costoCent])->toBe([$daCredito, $costo]);
})->with([
    'factura con IGV' => [ComprobanteDeCompra::Factura, 1800, null, true, 10000],
    'factura de un producto sin IGV' => [ComprobanteDeCompra::Factura, 0, null, false, 11800],
    'boleta' => [ComprobanteDeCompra::Boleta, 1800, null, false, 11800],
    'sin comprobante' => [ComprobanteDeCompra::SinComprobante, 0, null, false, 11800],
    'el restaurante lo cambia' => [ComprobanteDeCompra::Factura, 1800, false, false, 11800],
]);

it('rechaza compras con importes inválidos', function () {
    expect(RechazosDeCosteo::de(fn () => CompraDeInsumo::registrar(ComprobanteDeCompra::Factura, 100, 101)))->toBe('igv_invalido')
        ->and(RechazosDeCosteo::de(fn () => CompraDeInsumo::registrar(ComprobanteDeCompra::Factura, -1, 0)))->toBe('importe_negativo')
        ->and(RechazosDeCosteo::de(fn () => CompraDeInsumo::registrar(ComprobanteDeCompra::Factura, 100, -1)))->toBe('importe_negativo');
});

it('solo una entrada cambia el costo promedio', function (TipoDeMovimientoDeStock $tipo, int $cantidad, int $stock, int $costo) {
    expect(new Existencia(5000000, 1850)->mover($tipo, $cantidad, 2000))->toEqual(new Existencia($stock, $costo));
})->with([
    'compra' => [TipoDeMovimientoDeStock::Compra, 10000000, 15000000, 1950],
    'producción' => [TipoDeMovimientoDeStock::ProduccionEntrada, 10000000, 15000000, 1950],
    'merma' => [TipoDeMovimientoDeStock::Merma, -1000000, 4000000, 1850],
    'venta que deja el stock en negativo' => [TipoDeMovimientoDeStock::Venta, -6000000, -1000000, 1850],
    'sobrante del conteo' => [TipoDeMovimientoDeStock::AjusteDeConteo, 1000000, 6000000, 1850],
]);
