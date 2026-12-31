<?php

declare(strict_types=1);

namespace Pos\Domain\Canales;

final class FranjasDeReserva
{
    private const int MINUTOS_POR_HORA = 60;

    /** @return list<string> */
    public static function entre(string $desde, string $hasta, int $cadaMin): array
    {
        $franjas = [];
        for ($minuto = self::enMinutos($desde); $minuto <= self::enMinutos($hasta); $minuto += $cadaMin) {
            $franjas[] = sprintf('%02d:%02d', intdiv($minuto, self::MINUTOS_POR_HORA), $minuto % self::MINUTOS_POR_HORA);
        }

        return $franjas;
    }

    private static function enMinutos(string $hora): int
    {
        [$horas, $minutos] = explode(':', $hora);

        return (int) $horas * self::MINUTOS_POR_HORA + (int) $minutos;
    }
}
