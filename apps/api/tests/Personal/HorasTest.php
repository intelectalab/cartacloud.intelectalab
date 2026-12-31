<?php

use Pos\Domain\Personal\ComparacionDeHoras;
use Pos\Domain\Personal\HorasTrabajadas;
use Pos\Domain\Personal\Marcacion;
use Pos\Domain\Personal\PersonalInvalido;
use Pos\Domain\Personal\TipoDeMarcacion;
use Pos\Domain\Personal\TurnoProgramado;

function entrada(int $persona, string $momento): Marcacion
{
    return new Marcacion($persona, TipoDeMarcacion::Entrada, new DateTimeImmutable($momento));
}

function salida(int $persona, string $momento): Marcacion
{
    return new Marcacion($persona, TipoDeMarcacion::Salida, new DateTimeImmutable($momento));
}

it('mide las horas programadas de un turno', function (string $inicio, string $fin, int $segundos) {
    expect(new TurnoProgramado(1, $inicio, $fin, 1000)->segundos)->toBe($segundos);
})->with([
    'de día' => ['09:00', '17:00', 28800],
    'con minutos' => ['09:00', '13:20', 15600],
    'cruza la medianoche' => ['18:00', '02:00', 28800],
    'termina a medianoche' => ['18:00', '00:00', 21600],
    'formato de la base de datos' => ['22:30:00', '03:15:00', 17100],
]);

it('rechaza un turno programado inválido', function (string $inicio, string $fin, int $costo, string $motivo) {
    expect(fn () => new TurnoProgramado(1, $inicio, $fin, $costo))->toThrow(PersonalInvalido::class, $motivo);
})->with([
    'sin duración' => ['09:00', '09:00', 1000, 'turno_sin_duracion'],
    'hora imposible' => ['09:00', '25:00', 1000, 'hora_invalida'],
    'costo negativo' => ['09:00', '17:00', -1, 'monto_invalido'],
]);

it('suma los tramos marcados de cada persona', function () {
    $horas = HorasTrabajadas::calcular([
        salida(2, '2026-12-05T21:15:00-05:00'),
        entrada(1, '2026-12-05T18:00:00-05:00'),
        entrada(2, '2026-12-05T12:00:00-05:00'),
        salida(2, '2026-12-05T16:00:00-05:00'),
        salida(1, '2026-12-06T07:30:00Z'),
        entrada(2, '2026-12-05T18:00:00-05:00'),
    ]);

    expect(array_map(fn ($persona) => [$persona->personaId, $persona->segundos, count($persona->tramos)], $horas))
        ->toBe([[1, 30600, 1], [2, 26100, 2]])
        ->and($horas[0]->sinPareja)->toBe([])
        ->and($horas[1]->sinPareja)->toBe([]);
});

it('señala las marcas sin pareja y no inventa sus horas', function (array $marcas, int $segundos, array $sinPareja) {
    $persona = HorasTrabajadas::calcular($marcas)[0];

    expect($persona->segundos)->toBe($segundos)
        ->and(array_map(fn (Marcacion $marca) => $marca->tipo->value.' '.$marca->ocurridoEn->format('H:i'), $persona->sinPareja))
        ->toBe($sinPareja);
})->with([
    'olvidó la salida' => [[entrada(1, '2026-12-05 08:00')], 0, ['entrada 08:00']],
    'olvidó la entrada' => [[salida(1, '2026-12-05 16:00')], 0, ['salida 16:00']],
    'dos entradas seguidas' => [
        [entrada(1, '2026-12-05 08:00'), entrada(1, '2026-12-05 10:00'), salida(1, '2026-12-05 16:00')],
        21600, ['entrada 08:00'],
    ],
    'dos salidas seguidas' => [
        [entrada(1, '2026-12-05 08:00'), salida(1, '2026-12-05 12:00'), salida(1, '2026-12-05 16:00')],
        14400, ['salida 16:00'],
    ],
]);

it('sale y vuelve a entrar en el mismo instante', function () {
    $persona = HorasTrabajadas::calcular([
        entrada(1, '2026-12-05 08:00'), entrada(1, '2026-12-05 12:00'),
        salida(1, '2026-12-05 12:00'), salida(1, '2026-12-05 16:00'),
    ])[0];

    expect($persona->segundos)->toBe(28800)->and($persona->sinPareja)->toBe([]);
});

it('compara lo programado con lo trabajado', function () {
    $filas = ComparacionDeHoras::calcular(
        [
            new TurnoProgramado(1, '18:00', '02:00', 1000),
            new TurnoProgramado(3, '09:00', '13:00', 1000),
            new TurnoProgramado(3, '18:00', '22:00', 1000),
        ],
        HorasTrabajadas::calcular([
            entrada(1, '2026-12-05 18:00'), salida(1, '2026-12-06 02:30'),
            entrada(2, '2026-12-05 08:00'), salida(2, '2026-12-05 09:00'),
        ]),
    );

    expect(array_map(
        fn ($fila) => [$fila->personaId, $fila->programadosSeg, $fila->trabajadosSeg, $fila->diferenciaSeg],
        $filas,
    ))->toBe([
        [1, 28800, 30600, 1800],
        [2, 0, 3600, 3600],
        [3, 28800, 0, -28800],
    ]);
});

it('expresa las horas en milésimos', function (int $segundos, int $horasMil) {
    expect(HorasTrabajadas::enMilesimos($segundos))->toBe($horasMil);
})->with([[28800, 8000], [30600, 8500], [30000, 8333], [6000, 1667], [0, 0]]);

it('cuenta cada tramo en el periodo del día operativo de su entrada', function (string $desde, string $hasta, array $esperado) {
    $horas = HorasTrabajadas::delPeriodo([
        entrada(1, '2026-12-31T20:00:00-05:00'), salida(1, '2027-01-01T06:00:00-05:00'),
        entrada(1, '2027-01-01T18:00:00-05:00'), salida(1, '2027-01-01T22:00:00-05:00'),
        entrada(2, '2027-01-01T02:00:00-05:00'), salida(2, '2027-01-01T03:00:00-05:00'),
        entrada(3, '2027-01-01T12:00:00-05:00'),
    ], $desde, $hasta, 'America/Lima', '05:00');

    expect(array_map(fn ($persona) => [$persona->personaId, $persona->segundos, count($persona->sinPareja)], $horas))
        ->toBe($esperado);
})->with([
    'diciembre' => ['2026-12-01', '2026-12-31', [[1, 36000, 0], [2, 3600, 0]]],
    'enero' => ['2027-01-01', '2027-01-31', [[1, 14400, 0], [3, 0, 1]]],
    'febrero' => ['2027-02-01', '2027-02-28', []],
]);
