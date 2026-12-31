<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

final readonly class DiferenciaDeConteo
{
    public function __construct(
        public int $cantidadMil,
        public int $costoUnitMc,
        public int $valorMc,
        public int $valorCent,
    ) {}
}
