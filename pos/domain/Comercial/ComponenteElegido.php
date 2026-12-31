<?php

declare(strict_types=1);

namespace Pos\Domain\Comercial;

final readonly class ComponenteElegido
{
    /** @param  list<int>  $opcionesCent */
    public function __construct(
        public int $cantidadMil,
        public int $recargoCent,
        public array $opcionesCent,
    ) {}
}
