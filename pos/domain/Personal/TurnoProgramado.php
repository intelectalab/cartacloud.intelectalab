<?php

declare(strict_types=1);

namespace Pos\Domain\Personal;

use Pos\Domain\Caja\CajaInvalida;
use Pos\Domain\Caja\HoraDelDia;

final readonly class TurnoProgramado extends TiempoConCosto
{
    private const int SEGUNDOS_POR_DIA = 86400;

    public function __construct(
        public int $personaId,
        string $inicio,
        string $fin,
        int $costoHoraCent,
    ) {
        parent::__construct(self::duracion($inicio, $fin), $costoHoraCent);
    }

    private static function duracion(string $inicio, string $fin): int
    {
        try {
            $segundos = HoraDelDia::enSegundos($fin) - HoraDelDia::enSegundos($inicio);
        } catch (CajaInvalida) {
            throw new PersonalInvalido(MotivoDePersonal::HoraInvalida);
        }
        if ($segundos === 0) {
            throw new PersonalInvalido(MotivoDePersonal::TurnoSinDuracion);
        }

        return $segundos < 0 ? $segundos + self::SEGUNDOS_POR_DIA : $segundos;
    }
}
