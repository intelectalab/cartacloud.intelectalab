<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

use DateInvalidTimeZoneException;
use DateTimeImmutable;
use DateTimeZone;

final readonly class DiaOperativo
{
    public static function de(DateTimeImmutable $instante, string $zona, string $horaDeCorte): string
    {
        $local = self::enZona($instante, $zona);
        $antesDelCorte = HoraDelDia::enSegundos($local->format('H:i:s')) < HoraDelDia::enSegundos($horaDeCorte);

        return ($antesDelCorte ? $local->modify('-1 day') : $local)->format('Y-m-d');
    }

    public static function fechaDeEmision(DateTimeImmutable $cobradaEn, string $zona): string
    {
        return self::enZona($cobradaEn, $zona)->format('Y-m-d');
    }

    private static function enZona(DateTimeImmutable $instante, string $zona): DateTimeImmutable
    {
        try {
            return $instante->setTimezone(new DateTimeZone($zona));
        } catch (DateInvalidTimeZoneException) {
            throw new CajaInvalida(MotivoDeCaja::ZonaInvalida);
        }
    }
}
