<?php

declare(strict_types=1);

namespace Pos\Domain\Suscripcion;

use DateInterval;
use DatePeriod;
use DateTimeImmutable;

final readonly class LocalSinFacturar
{
    /** @param  list<string>  $feriados */
    public static function dias(string $ultimoDia, string $hoy, array $feriados): int
    {
        $desde = new DateTimeImmutable($ultimoDia)->modify('+1 day');
        $hasta = new DateTimeImmutable($hoy);
        if ($desde >= $hasta) {
            return 0;
        }
        $dias = 0;
        foreach (new DatePeriod($desde, new DateInterval('P1D'), $hasta) as $dia) {
            $dias += in_array($dia->format('Y-m-d'), $feriados, true) ? 0 : 1;
        }

        return $dias;
    }
}
