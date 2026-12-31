<?php

namespace App\Console\Commands;

use DateTimeImmutable;
use Illuminate\Console\Command;
use Pos\Infrastructure\Reportes\ResumenesDeVenta;

final class PeriodoDelComando
{
    /** @return array{string, string} */
    public static function de(Command $comando, ResumenesDeVenta $resumenes): array
    {
        return [
            self::dia($comando, 'desde') ?? $resumenes->desdeCuando(config()->integer('reportes.dias_de_repaso')),
            self::dia($comando, 'hasta') ?? $resumenes->ultimoDiaCerrado(),
        ];
    }

    private static function dia(Command $comando, string $opcion): ?string
    {
        $dia = $comando->option($opcion);
        if ($dia === null) {
            return null;
        }
        $fecha = is_string($dia) ? DateTimeImmutable::createFromFormat('!Y-m-d', $dia) : false;
        if ($fecha === false || $fecha->format('Y-m-d') !== $dia) {
            $comando->fail("Escribe --$opcion como 2026-12-31.");
        }

        return $dia;
    }
}
