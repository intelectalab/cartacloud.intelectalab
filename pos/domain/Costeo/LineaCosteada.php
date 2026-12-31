<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

final readonly class LineaCosteada
{
    public function __construct(
        public int $insumoId,
        public int $cantidadBrutaMil,
        public int $costoMc,
    ) {}
}
