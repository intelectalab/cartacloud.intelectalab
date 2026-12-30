<?php

declare(strict_types=1);

namespace Pos\Domain\Calculo;

final readonly class DivisionDeCuenta
{
    /** @return list<int> */
    public static function enPartes(int $totalCent, int $partes): array
    {
        EnteroExacto::verificar($totalCent);
        EnteroExacto::verificar($partes);
        if ($partes < 2 || $totalCent < $partes) {
            throw new CalculoInvalido(MotivoDeRechazo::PartesInvalidas);
        }

        $parte = intdiv($totalCent, $partes);

        return [...array_fill(0, $partes - 1, $parte), $parte + $totalCent % $partes];
    }
}
