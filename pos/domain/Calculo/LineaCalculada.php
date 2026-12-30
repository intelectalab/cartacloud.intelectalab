<?php

declare(strict_types=1);

namespace Pos\Domain\Calculo;

final readonly class LineaCalculada
{
    public function __construct(
        public int $totalCent,
        public int $valorVentaCent,
        public int $igvCent,
        public AfectacionIgv $afectacion,
    ) {}
}
