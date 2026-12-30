<?php

declare(strict_types=1);

namespace Pos\Domain\Calculo;

final readonly class ComprobanteCalculado
{
    /** @param  list<LineaCalculada>  $lineas */
    public function __construct(
        public array $lineas,
        public int $totalGravadoCent,
        public int $totalExoneradoCent,
        public int $totalInafectoCent,
        public int $totalIgvCent,
        public int $totalIcbperCent,
        public int $totalRecargoCent,
        public int $importeTotalCent,
    ) {}
}
