<?php

declare(strict_types=1);

namespace Pos\Domain\Calculo;

final readonly class EnteroExacto
{
    private const int MAXIMO = 9007199254740991;

    public static function verificar(int $valor): int
    {
        if ($valor > self::MAXIMO || $valor < -self::MAXIMO) {
            throw new CalculoInvalido(MotivoDeRechazo::FueraDeRango);
        }

        return $valor;
    }

    public static function multiplicar(int $a, int $b): int
    {
        self::verificar($a);
        self::verificar($b);
        if ($b !== 0 && abs($a) > intdiv(self::MAXIMO, abs($b))) {
            throw new CalculoInvalido(MotivoDeRechazo::FueraDeRango);
        }

        return $a * $b;
    }

    public static function sumar(int ...$valores): int
    {
        $suma = 0;
        foreach ($valores as $valor) {
            $suma = self::verificar($suma + self::verificar($valor));
        }

        return $suma;
    }
}
