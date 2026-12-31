<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

final readonly class RecetaCosteada
{
    /** @param  list<LineaCosteada>  $lineas */
    public function __construct(
        public array $lineas,
        public int $costoMc,
        public int $costoCent,
    ) {}
}
