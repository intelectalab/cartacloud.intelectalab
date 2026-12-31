<?php

declare(strict_types=1);

namespace Pos\Domain\Sincronizacion;

final readonly class TotalesDeclarados
{
    public function __construct(
        public int $consumoCent,
        public int $descuentoCent,
        public int $recargoCent,
        public int $icbperCent,
        public int $propinaCent,
        public int $totalCent,
    ) {}
}
