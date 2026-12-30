<?php

declare(strict_types=1);

namespace Pos\Domain\Calculo;

final readonly class LineaPorCalcular
{
    public function __construct(
        public int $precioUnitCent,
        public int $cantidadMil,
        public int $descuentoCent,
        public string $afectacionIgv,
        public int $tasaBp,
    ) {}
}
