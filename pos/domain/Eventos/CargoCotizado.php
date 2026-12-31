<?php

declare(strict_types=1);

namespace Pos\Domain\Eventos;

final readonly class CargoCotizado
{
    public function __construct(
        public int $montoCent,
        public int $costoCent,
    ) {}
}
