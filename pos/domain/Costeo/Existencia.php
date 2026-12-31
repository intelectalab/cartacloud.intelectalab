<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

use Pos\Domain\Calculo\EnteroExacto;

final readonly class Existencia
{
    public function __construct(
        public int $cantidadMil,
        public int $costoPromedioMc,
    ) {
        CosteoInvalido::si($costoPromedioMc < 0, MotivoDeCosteoInvalido::ImporteNegativo);
    }

    public function mover(TipoDeMovimientoDeStock $tipo, int $cantidadMil, int $costoUnitMc): self
    {
        return $tipo->recalculaElCosto()
            ? CostoPromedio::alEntrar($this, $cantidadMil, $costoUnitMc)
            : new self(EnteroExacto::sumar($this->cantidadMil, $cantidadMil), $this->costoPromedioMc);
    }
}
