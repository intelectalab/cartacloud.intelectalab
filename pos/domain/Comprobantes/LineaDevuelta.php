<?php

declare(strict_types=1);

namespace Pos\Domain\Comprobantes;

final readonly class LineaDevuelta
{
    public function __construct(
        public int $orden,
        public int $cantidadMil,
        public int $valorVentaCent,
        public int $igvCent,
    ) {}

    public function totalCent(): int
    {
        return $this->valorVentaCent + $this->igvCent;
    }
}
