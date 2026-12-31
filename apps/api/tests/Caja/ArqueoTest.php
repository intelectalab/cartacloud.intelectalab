<?php

use Pos\Domain\Caja\Arqueo;
use Pos\Domain\Caja\CajaInvalida;
use Pos\Domain\Caja\ConteoDeEfectivo;
use Pos\Domain\Caja\EsperadoDelTurno;
use Pos\Domain\Caja\FormaDePago;
use Pos\Domain\Caja\MovimientoDeCaja;
use Pos\Domain\Caja\Pago;
use Pos\Domain\Caja\TipoDeMovimiento;

function pagosDelTurno(): array
{
    return [
        new Pago(FormaDePago::Efectivo, 3000),
        new Pago(FormaDePago::Yape, 3000),
        new Pago(FormaDePago::Tarjeta, 2450),
        new Pago(FormaDePago::Tarjeta, 500, esPropina: true),
        new Pago(FormaDePago::Efectivo, 8000),
        new Pago(FormaDePago::Efectivo, 1000, esPropina: true),
    ];
}

function movimientosDelTurno(): array
{
    return [
        new MovimientoDeCaja(TipoDeMovimiento::Ingreso, 5000, 'Sencillo del banco'),
        new MovimientoDeCaja(TipoDeMovimiento::Egreso, 4550, 'Pago al proveedor de verduras'),
        new MovimientoDeCaja(TipoDeMovimiento::AperturaCajon, 0, 'Cambio de billete'),
    ];
}

function declarar(array $montos): array
{
    return [...array_fill_keys(['efectivo', 'tarjeta', 'yape', 'plin', 'transferencia', 'tarjeta_regalo'], 0), ...$montos];
}

it('suma fondo, cobros, propinas y movimientos en el efectivo esperado', function () {
    $esperado = EsperadoDelTurno::porForma(20000, pagosDelTurno(), movimientosDelTurno());

    expect($esperado)->toBe([
        'efectivo' => 32450,
        'tarjeta' => 2950,
        'yape' => 3000,
        'plin' => 0,
        'transferencia' => 0,
        'tarjeta_regalo' => 0,
        'cortesia' => 0,
    ]);
});

it('un turno sin ventas espera solo el fondo', function () {
    expect(EsperadoDelTurno::porForma(15000, [], [])['efectivo'])->toBe(15000);
});

it('rechaza fondo o movimientos inválidos', function (Closure $crear, string $motivo) {
    expect($crear)->toThrow(CajaInvalida::class, $motivo);
})->with([
    'fondo negativo' => [fn () => EsperadoDelTurno::porForma(-1, [], []), 'monto_invalido'],
    'movimiento negativo' => [fn () => new MovimientoDeCaja(TipoDeMovimiento::Egreso, -1, 'Taxi'), 'monto_invalido'],
    'movimiento sin causa' => [fn () => new MovimientoDeCaja(TipoDeMovimiento::Ingreso, 100, '  '), 'causa_faltante'],
    'apertura de cajón con dinero' => [fn () => new MovimientoDeCaja(TipoDeMovimiento::AperturaCajon, 100, 'Cambio'), 'monto_invalido'],
]);

it('muestra la diferencia por forma de pago', function () {
    $arqueo = Arqueo::comparar(
        ['efectivo' => 32450, 'tarjeta' => 2950, 'yape' => 3000],
        declarar(['efectivo' => 31950, 'tarjeta' => 3150, 'yape' => 3000]),
    );

    expect(array_map(fn ($linea) => [$linea->forma->value, $linea->diferenciaCent], $arqueo->porForma))
        ->toBe([['efectivo', -500], ['tarjeta', 200], ['yape', 0], ['plin', 0], ['transferencia', 0], ['tarjeta_regalo', 0]])
        ->and($arqueo->esperadoCent)->toBe(38400)
        ->and($arqueo->declaradoCent)->toBe(38100)
        ->and($arqueo->diferenciaCent)->toBe(-300);
});

it('suma lo que falta en cada forma sin compensarlo con sobrantes', function (int $tarjeta, int $faltante) {
    $arqueo = Arqueo::comparar(
        ['efectivo' => 10000, 'tarjeta' => 5000],
        declarar(['efectivo' => 9500, 'tarjeta' => $tarjeta]),
    );

    expect($arqueo->faltanteCent())->toBe($faltante);
})->with([
    'la otra forma cuadra' => [5000, 500],
    'la otra forma sobra lo mismo' => [5500, 500],
    'faltan las dos' => [4900, 600],
]);

it('la cortesía no se declara ni cuenta en el arqueo', function () {
    $arqueo = Arqueo::comparar(['efectivo' => 10000, 'cortesia' => 4000], declarar(['efectivo' => 10000]));

    expect($arqueo->esperadoCent)->toBe(10000)->and($arqueo->faltanteCent())->toBe(0);
});

it('exige declarar cada forma sin revelar lo esperado', function (array $declarado, string $motivo) {
    expect(fn () => Arqueo::comparar(['efectivo' => 100], $declarado))->toThrow(CajaInvalida::class, $motivo);
})->with([
    'falta una forma aunque se esperaba cero' => [['efectivo' => 100], 'forma_sin_declarar'],
    'declara una cortesía' => [declarar(['cortesia' => 0]), 'forma_no_se_declara'],
    'monto negativo' => [declarar(['efectivo' => -1]), 'monto_invalido'],
]);

it('suma el conteo por denominación', function () {
    expect(ConteoDeEfectivo::total([10000 => 2, 2000 => 5, 500 => 3, 50 => 7, 10 => 4]))->toBe(31890)
        ->and(ConteoDeEfectivo::total([]))->toBe(0);
});

it('rechaza un conteo imposible', function (array $conteo) {
    expect(fn () => ConteoDeEfectivo::total($conteo))->toThrow(CajaInvalida::class, 'monto_invalido');
})->with([
    'denominación cero' => [[0 => 1]],
    'cantidad negativa' => [[1000 => -1]],
]);
