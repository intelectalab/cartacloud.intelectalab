<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

final readonly class PlatoClasificado
{
    public function __construct(
        public int $productoId,
        public int $unidadesMil,
        public int $contribucionTotalCent,
        public ?int $contribucionUnitCent,
        public ?Cuadrante $cuadrante,
    ) {}
}
