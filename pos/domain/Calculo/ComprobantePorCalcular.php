<?php

declare(strict_types=1);

namespace Pos\Domain\Calculo;

final readonly class ComprobantePorCalcular
{
    /** @param  list<LineaPorCalcular>  $lineas */
    public function __construct(
        public array $lineas,
        public int $bolsas,
        public int $icbperMontoCent,
        public ?Recargo $recargo,
    ) {}
}
