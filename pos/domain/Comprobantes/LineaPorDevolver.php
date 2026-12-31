<?php

declare(strict_types=1);

namespace Pos\Domain\Comprobantes;

final readonly class LineaPorDevolver
{
    public function __construct(
        public int $orden,
        public int $cantidadMil,
        public int $valorVentaCent,
        public int $igvCent,
        public int $tasaBp,
        public int $devueltoMil = 0,
        public int $devueltoValorCent = 0,
        public int $devueltoIgvCent = 0,
    ) {}

    public function quedaMil(): int
    {
        return $this->cantidadMil - $this->devueltoMil;
    }

    public function totalCent(): int
    {
        return $this->valorVentaCent + $this->igvCent;
    }

    public function quedaCent(): int
    {
        return $this->totalCent() - $this->devueltoValorCent - $this->devueltoIgvCent;
    }
}
