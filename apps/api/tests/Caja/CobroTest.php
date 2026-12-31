<?php

use Pos\Domain\Caja\CajaInvalida;
use Pos\Domain\Caja\Cobro;
use Pos\Domain\Caja\FormaDePago;
use Pos\Domain\Caja\MotivoDeCaja;
use Pos\Domain\Caja\Pago;

function rechazoDeCobro(int $cuenta, array $pagos, ?int $recibido = null): ?MotivoDeCaja
{
    try {
        Cobro::calcular($cuenta, $pagos, $recibido);
    } catch (CajaInvalida $error) {
        return $error->motivo;
    }

    return null;
}

it('da vuelto solo sobre la parte en efectivo de un pago mixto', function () {
    $cobro = Cobro::calcular(8450, [
        new Pago(FormaDePago::Yape, 3000),
        new Pago(FormaDePago::Tarjeta, 2450),
        new Pago(FormaDePago::Efectivo, 3000),
    ], 5000);

    expect($cobro->vueltoCent)->toBe(2000)
        ->and($cobro->propinaCent)->toBe(0)
        ->and($cobro->cobradoCent)->toBe(8450);
});

it('cuenta la propina aparte del consumo', function () {
    $cobro = Cobro::calcular(8450, [
        new Pago(FormaDePago::Tarjeta, 8450),
        new Pago(FormaDePago::Tarjeta, 500, esPropina: true),
    ]);

    expect($cobro->cuentaCent)->toBe(8450)
        ->and($cobro->propinaCent)->toBe(500)
        ->and($cobro->cobradoCent)->toBe(8950)
        ->and($cobro->vueltoCent)->toBe(0);
});

it('descuenta del vuelto la propina en efectivo', function () {
    $cobro = Cobro::calcular(8000, [
        new Pago(FormaDePago::Efectivo, 8000),
        new Pago(FormaDePago::Efectivo, 1000, esPropina: true),
    ], 10000);

    expect($cobro->vueltoCent)->toBe(1000);
});

it('acepta el efectivo exacto', function () {
    expect(Cobro::calcular(1330, [new Pago(FormaDePago::Efectivo, 1330)], 1330)->vueltoCent)->toBe(0);
});

it('no cobra si los pagos no cuadran', function (int $cuenta, array $pagos, ?int $recibido, MotivoDeCaja $motivo) {
    expect(rechazoDeCobro($cuenta, $pagos, $recibido))->toBe($motivo);
})->with([
    'falta un céntimo' => [1000, [new Pago(FormaDePago::Yape, 999)], null, MotivoDeCaja::PagosNoCuadran],
    'sobra un céntimo' => [1000, [new Pago(FormaDePago::Yape, 1001)], null, MotivoDeCaja::PagosNoCuadran],
    'la propina no paga el consumo' => [1000, [new Pago(FormaDePago::Yape, 900), new Pago(FormaDePago::Yape, 100, true)], null, MotivoDeCaja::PagosNoCuadran],
    'efectivo que no alcanza' => [1000, [new Pago(FormaDePago::Efectivo, 1000)], 999, MotivoDeCaja::EfectivoInsuficiente],
    'efectivo que no cubre la propina' => [1000, [new Pago(FormaDePago::Efectivo, 1000), new Pago(FormaDePago::Efectivo, 100, true)], 1000, MotivoDeCaja::EfectivoInsuficiente],
    'efectivo sin indicar lo recibido' => [1000, [new Pago(FormaDePago::Efectivo, 1000)], null, MotivoDeCaja::EfectivoInsuficiente],
    'recibido sin parte en efectivo' => [1000, [new Pago(FormaDePago::Yape, 1000)], 2000, MotivoDeCaja::RecibidoSinEfectivo],
    'cuenta negativa' => [-1, [], null, MotivoDeCaja::MontoInvalido],
]);

it('rechaza un pago sin monto', function (int $monto) {
    expect(fn () => new Pago(FormaDePago::Yape, $monto))->toThrow(CajaInvalida::class, 'monto_invalido');
})->with([0, -100]);

it('no acepta propina con cortesía pero sí con tarjeta de regalo', function () {
    expect(fn () => new Pago(FormaDePago::Cortesia, 500, esPropina: true))
        ->toThrow(CajaInvalida::class, 'propina_con_cortesia')
        ->and(new Pago(FormaDePago::TarjetaRegalo, 500, esPropina: true)->montoCent)->toBe(500);
});
