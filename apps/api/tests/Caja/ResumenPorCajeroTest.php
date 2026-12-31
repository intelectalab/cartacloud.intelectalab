<?php

use Pos\Domain\Caja\CajaInvalida;
use Pos\Domain\Caja\ResumenPorCajero;
use Pos\Domain\Caja\TurnoCerrado;

it('suma diferencias y recargo por cajero dentro del periodo', function () {
    $turnos = [
        new TurnoCerrado(7, '2026-12-01', -2000, 4100),
        new TurnoCerrado(3, '2026-12-01', 0, 1000),
        new TurnoCerrado(7, '2026-12-15', 1500, 900),
        new TurnoCerrado(7, '2026-12-31', -300, 0),
        new TurnoCerrado(7, '2026-11-30', -99999, 99999),
        new TurnoCerrado(3, '2027-01-01', -99999, 99999),
    ];

    $filas = array_map(get_object_vars(...), ResumenPorCajero::calcular($turnos, '2026-12-01', '2026-12-31'));

    expect($filas)->toBe([
        ['cajeroId' => 3, 'turnos' => 1, 'faltanteCent' => 0, 'sobranteCent' => 0, 'diferenciaCent' => 0, 'recargoCent' => 1000],
        ['cajeroId' => 7, 'turnos' => 3, 'faltanteCent' => 2300, 'sobranteCent' => 1500, 'diferenciaCent' => -800, 'recargoCent' => 5000],
    ]);
});

it('un periodo sin turnos no tiene filas', function () {
    expect(ResumenPorCajero::calcular([], '2026-12-01', '2026-12-01'))->toBe([]);
});

it('rechaza un periodo o un recargo inválidos', function (Closure $crear, string $motivo) {
    expect($crear)->toThrow(CajaInvalida::class, $motivo);
})->with([
    'periodo al revés' => [fn () => ResumenPorCajero::calcular([], '2026-12-02', '2026-12-01'), 'periodo_invalido'],
    'fecha que no existe' => [fn () => ResumenPorCajero::calcular([], '2026-02-30', '2026-12-01'), 'periodo_invalido'],
    'recargo negativo' => [fn () => new TurnoCerrado(1, '2026-12-01', 0, -1), 'monto_invalido'],
]);
