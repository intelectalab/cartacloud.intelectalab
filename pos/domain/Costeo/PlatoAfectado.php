<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

final readonly class PlatoAfectado
{
    public Margen $antes;

    public Margen $despues;

    public function __construct(
        public int $productoId,
        int $valorVentaCent,
        int $costoAntesMc,
        int $costoDespuesMc,
        public bool $costoCompleto = true,
    ) {
        $this->antes = Margen::calcular($valorVentaCent, $costoAntesMc);
        $this->despues = Margen::calcular($valorVentaCent, $costoDespuesMc);
    }

    public function margenCae(): bool
    {
        return $this->despues->contribucionMc < $this->antes->contribucionMc;
    }
}
