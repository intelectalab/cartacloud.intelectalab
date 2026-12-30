<?php

declare(strict_types=1);

namespace Pos\Domain\Calculo;

final readonly class Redondeo
{
    public static function dividir(int $numerador, int $divisor): int
    {
        $resto = $numerador % $divisor;
        $cociente = intdiv($numerador, $divisor);

        return $resto >= $divisor - $resto ? $cociente + 1 : $cociente;
    }
}
