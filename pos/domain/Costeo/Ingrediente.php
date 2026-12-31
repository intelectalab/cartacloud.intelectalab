<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

final readonly class Ingrediente
{
    public function __construct(
        public int $insumoId,
        public int $cantidadNetaMil,
        public int $rendimientoBp,
    ) {}
}
