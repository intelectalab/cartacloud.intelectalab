<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

final readonly class HoraDelDia
{
    private const int SEGUNDOS_POR_HORA = 3600;

    private const int SEGUNDOS_POR_MINUTO = 60;

    public static function enSegundos(string $hora): int
    {
        if (preg_match('/\A([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?\z/', $hora, $partes) !== 1) {
            throw new CajaInvalida(MotivoDeCaja::HoraInvalida);
        }

        return (int) $partes[1] * self::SEGUNDOS_POR_HORA
            + (int) $partes[2] * self::SEGUNDOS_POR_MINUTO
            + (int) ($partes[3] ?? 0);
    }
}
