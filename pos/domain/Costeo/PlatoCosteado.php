<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

final readonly class PlatoCosteado
{
    /** @param  list<int>  $sinCosto */
    public function __construct(
        public RecetaCosteada $receta,
        public array $sinCosto,
    ) {}
}
