<?php

declare(strict_types=1);

namespace Pos\Domain\Cadena;

final readonly class ItemDeLista
{
    public function __construct(
        public int $id,
        public bool $obligatorio,
        public bool $exigeFoto,
        public int $peso,
    ) {}
}
