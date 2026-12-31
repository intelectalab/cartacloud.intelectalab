<?php

declare(strict_types=1);

namespace Pos\Domain\Cadena;

final class DiasDeLista
{
    /**
     * @param  list<string>  $trabajados
     * @param  list<string>  $firmados
     * @return list<string>|null
     */
    public static function esperados(MomentoDeLista $momento, array $trabajados, array $firmados, string $creada, string $hoy): ?array
    {
        if (! $momento->esDiaria()) {
            return null;
        }
        $limite = $momento === MomentoDeLista::Cierre ? $hoy : null;
        $pendientes = array_filter($trabajados, fn (string $dia): bool => $dia >= $creada && ($limite === null || $dia < $limite));
        $dias = array_values(array_unique([...$pendientes, ...$firmados]));
        sort($dias);

        return $dias;
    }
}
