<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

final readonly class Fraccion
{
    public static function comparar(int $numeradorA, int $divisorA, int $numeradorB, int $divisorB): int
    {
        [$enteroA, $restoA] = self::separar($numeradorA, $divisorA);
        [$enteroB, $restoB] = self::separar($numeradorB, $divisorB);
        if ($enteroA !== $enteroB) {
            return $enteroA <=> $enteroB;
        }
        if ($restoA === 0 || $restoB === 0) {
            return $restoA <=> $restoB;
        }

        return self::comparar($divisorB, $restoB, $divisorA, $restoA);
    }

    /** @return array{int, int} */
    private static function separar(int $numerador, int $divisor): array
    {
        $entero = intdiv($numerador, $divisor);
        $resto = $numerador % $divisor;

        return $resto < 0 ? [$entero - 1, $resto + $divisor] : [$entero, $resto];
    }
}
