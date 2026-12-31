<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

final readonly class ImporteDeVenta
{
    public function __construct(
        public ConceptoDeVenta $concepto,
        public int $totalCent,
        public int $igvCent,
    ) {
        CosteoInvalido::si($totalCent < 0 || $igvCent < 0, MotivoDeCosteoInvalido::ImporteNegativo);
        CosteoInvalido::si($igvCent > $totalCent, MotivoDeCosteoInvalido::IgvInvalido);
    }
}
