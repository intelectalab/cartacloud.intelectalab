<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

final readonly class PreparacionCosteada
{
    public function __construct(
        public RecetaCosteada $receta,
        public int $costoUnitMc,
    ) {}
}
