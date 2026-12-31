<?php

declare(strict_types=1);

namespace Pos\Domain\Comercial;

final readonly class PrecioCalculado
{
    public function __construct(
        public int $precioUnitCent,
        public int $extrasCent,
    ) {}
}
