<?php

use Pos\Domain\Personal\Participante;
use Pos\Domain\Personal\PersonalInvalido;
use Pos\Domain\Personal\ReglaDeReparto;
use Pos\Domain\Personal\Reparto;
use Pos\Domain\Personal\RepartoDelRecargo;

function montos(array $lineas): array
{
    return array_column($lineas, 'montoCent', 'personaId');
}

function equipoDelSalon(): array
{
    return [
        new Participante(11, 40000, 10000),
        new Participante(12, 40000, 6000),
        new Participante(13, 20000, 5000),
    ];
}

it('reparte por horas trabajadas y da el residuo a las fracciones mayores', function () {
    $equipo = [new Participante(1, 48000), new Participante(2, 40000), new Participante(3, 30000)];

    expect(montos(Reparto::calcular(184000, ReglaDeReparto::Horas, $equipo)))
        ->toBe([1 => 74847, 2 => 62373, 3 => 46780]);
});

it('reparte en partes iguales sin mirar cuántas horas ni el factor', function () {
    expect(montos(Reparto::calcular(1000, ReglaDeReparto::PartesIguales, equipoDelSalon())))
        ->toBe([11 => 334, 12 => 333, 13 => 333]);
});

it('en partes iguales solo participa quien trabajó', function () {
    $equipo = [new Participante(1, 0), new Participante(2, 1000), new Participante(3, 40000)];

    expect(montos(Reparto::calcular(1001, ReglaDeReparto::PartesIguales, $equipo)))->toBe([1 => 0, 2 => 501, 3 => 500]);
});

it('reparte por horas ponderadas según el puesto', function () {
    expect(montos(Reparto::calcular(10000, ReglaDeReparto::HorasPonderadas, equipoDelSalon())))
        ->toBe([11 => 5406, 12 => 3243, 13 => 1351]);
});

it('guarda las horas y el factor que usó', function () {
    $ponderado = Reparto::calcular(10000, ReglaDeReparto::HorasPonderadas, equipoDelSalon());
    $porHoras = Reparto::calcular(10000, ReglaDeReparto::Horas, equipoDelSalon());

    expect([$ponderado[1]->horasMil, $ponderado[1]->factorBp])->toBe([40000, 6000])
        ->and([$porHoras[1]->horasMil, $porHoras[1]->factorBp])->toBe([40000, 10000]);
});

it('nunca da el residuo a quien no le toca nada', function () {
    $equipo = [new Participante(1, 0), new Participante(2, 1000), new Participante(3, 2000)];

    expect(montos(Reparto::calcular(100, ReglaDeReparto::Horas, $equipo)))->toBe([1 => 0, 2 => 33, 3 => 67]);
});

it('lo repartido siempre suma lo recaudado', function (ReglaDeReparto $regla) {
    foreach ([0, 1, 2, 7, 99, 10007, 184000, 99999999] as $pozo) {
        foreach ([1, 2, 3, 7, 30] as $personas) {
            $equipo = array_map(
                fn (int $n) => new Participante($n, 1000 + $n * 7331, 5000 + ($n % 4) * 1250),
                range(1, $personas),
            );
            $lineas = montos(Reparto::calcular($pozo, $regla, $equipo));

            expect(array_sum($lineas))->toBe($pozo)
                ->and($lineas)->toHaveCount($personas)
                ->and(min($lineas))->toBeGreaterThanOrEqual(0);
        }
    }
})->with(ReglaDeReparto::cases());

it('rechaza un reparto sin sentido', function (int $pozo, ReglaDeReparto $regla, Closure $equipo, string $motivo) {
    expect(fn () => Reparto::calcular($pozo, $regla, $equipo()))
        ->toThrow(PersonalInvalido::class, $motivo);
})->with([
    'pozo negativo' => [-1, ReglaDeReparto::Horas, fn () => equipoDelSalon(), 'monto_invalido'],
    'sin personas' => [100, ReglaDeReparto::PartesIguales, fn () => [], 'sin_participantes'],
    'partes iguales sin nadie que trabajara' => [100, ReglaDeReparto::PartesIguales, fn () => [new Participante(1, 0)], 'sin_base_de_reparto'],
    'nadie tiene horas' => [100, ReglaDeReparto::Horas, fn () => [new Participante(1, 0)], 'sin_base_de_reparto'],
    'todos los factores en cero' => [100, ReglaDeReparto::HorasPonderadas, fn () => [new Participante(1, 1000, 0)], 'sin_base_de_reparto'],
    'persona repetida' => [100, ReglaDeReparto::Horas, fn () => [new Participante(1, 1000), new Participante(1, 500)], 'persona_repetida'],
    'horas negativas' => [100, ReglaDeReparto::Horas, fn () => [new Participante(1, -1)], 'horas_invalidas'],
    'factor negativo' => [100, ReglaDeReparto::Horas, fn () => [new Participante(1, 1000, -1)], 'factor_invalido'],
]);

it('reparte el recargo entre todo el personal del local', function () {
    $lineas = RepartoDelRecargo::calcular(
        9000,
        [11, 12, 13],
        equipoDelSalon(),
    );

    expect(montos($lineas))->toBe([11 => 3600, 12 => 3600, 13 => 1800]);
});

it('usa en el recargo la regla del acuerdo', function () {
    $lineas = RepartoDelRecargo::calcular(
        9000,
        [13, 12, 11],
        equipoDelSalon(),
        ReglaDeReparto::PartesIguales,
    );

    expect(montos($lineas))->toBe([11 => 3000, 12 => 3000, 13 => 3000]);
});

it('no liquida el recargo si falta o sobra personal', function (array $personal, string $motivo) {
    expect(fn () => RepartoDelRecargo::calcular(9000, $personal, equipoDelSalon()))
        ->toThrow(PersonalInvalido::class, $motivo);
})->with([
    'queda alguien fuera' => [[11, 12, 13, 14], 'trabajador_excluido'],
    'participa alguien de otro local' => [[11, 12], 'persona_ajena_al_local'],
]);
