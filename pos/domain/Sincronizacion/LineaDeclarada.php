<?php

declare(strict_types=1);

namespace Pos\Domain\Sincronizacion;

use Pos\Domain\Calculo\LineaPorCalcular;

final readonly class LineaDeclarada
{
    public function __construct(
        public LineaPorCalcular $porCalcular,
        public int $totalCent,
        public int $valorVentaCent,
        public int $igvCent,
    ) {}
}
