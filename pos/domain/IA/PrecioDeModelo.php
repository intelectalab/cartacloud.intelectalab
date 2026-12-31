<?php

namespace Pos\Domain\IA;

final readonly class PrecioDeModelo
{
    private const int DIVISOR = 100_000_000_000;

    public function __construct(public int $entrada, public int $salida, public int $solesPorDolar) {}

    public function costoMc(Uso $uso): int
    {
        $producto = ($uso->entrada * $this->entrada + $uso->salida * $this->salida) * $this->solesPorDolar;

        return intdiv($producto + self::DIVISOR - 1, self::DIVISOR);
    }
}
