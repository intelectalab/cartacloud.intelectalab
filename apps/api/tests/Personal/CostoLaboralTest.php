<?php

use Pos\Domain\Personal\CostoLaboral;
use Pos\Domain\Personal\PersonalInvalido;
use Pos\Domain\Personal\TiempoConCosto;
use Pos\Domain\Personal\TurnoProgramado;

function semanaProgramada(): array
{
    return [
        new TurnoProgramado(1, '09:00', '17:00', 1250),
        new TurnoProgramado(2, '18:00', '02:00', 1100),
        new TurnoProgramado(3, '09:00', '13:20', 1000),
    ];
}

it('calcula el costo y su porcentaje contra la meta', function () {
    $costo = CostoLaboral::calcular(semanaProgramada(), 120000, 1900);

    expect($costo->costosCent)->toBe([10000, 8800, 4333])
        ->and($costo->costoCent)->toBe(23133)
        ->and($costo->segundos)->toBe(73200)
        ->and($costo->porcentajeBp)->toBe(1928)
        ->and($costo->excesoCent)->toBe(333)
        ->and($costo->superaLaMeta)->toBeTrue();
});

it('no supera la meta cuando la iguala', function () {
    $costo = CostoLaboral::calcular([new TiempoConCosto(36000, 1900)], 100000, 1900);

    expect($costo->porcentajeBp)->toBe(1900)
        ->and($costo->excesoCent)->toBe(0)
        ->and($costo->superaLaMeta)->toBeFalse();
});

it('informa cuánto queda bajo la meta', function () {
    $costo = CostoLaboral::calcular([new TiempoConCosto(36000, 1000)], 100000, 1900);

    expect($costo->excesoCent)->toBe(-9000)->and($costo->superaLaMeta)->toBeFalse();
});

it('redondea una vez por turno', function () {
    $medio = new TurnoProgramado(1, '09:00', '09:30', 1001);

    expect(CostoLaboral::calcular([$medio, $medio], 100000, null)->costoCent)->toBe(1002);
});

it('sin meta o sin venta no compara', function () {
    $sinMeta = CostoLaboral::calcular(semanaProgramada(), 120000, null);
    $sinVenta = CostoLaboral::calcular(semanaProgramada(), 0, 1900);

    expect($sinMeta->porcentajeBp)->toBe(1928)
        ->and($sinMeta->superaLaMeta)->toBeNull()
        ->and($sinMeta->excesoCent)->toBeNull()
        ->and($sinVenta->costoCent)->toBe(23133)
        ->and($sinVenta->porcentajeBp)->toBeNull()
        ->and($sinVenta->superaLaMeta)->toBeNull();
});

it('una semana vacía cuesta cero', function () {
    $costo = CostoLaboral::calcular([], 120000, 1900);

    expect($costo->costoCent)->toBe(0)->and($costo->porcentajeBp)->toBe(0);
});

it('rechaza datos negativos', function (Closure $crear) {
    expect($crear)->toThrow(PersonalInvalido::class, 'monto_invalido');
})->with([
    'venta' => [fn () => CostoLaboral::calcular([], -1, 1900)],
    'meta' => [fn () => CostoLaboral::calcular([], 1, -1)],
    'costo por hora' => [fn () => new TiempoConCosto(3600, -1)],
    'tiempo' => [fn () => new TiempoConCosto(-1, 1000)],
]);
