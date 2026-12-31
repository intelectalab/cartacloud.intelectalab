<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

final readonly class AjusteDeConteo
{
    public function __construct(
        public int $cantidadMil,
        public int $costoUnitMc,
        public string $causa,
    ) {}
}
