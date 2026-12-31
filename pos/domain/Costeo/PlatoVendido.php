<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

use Pos\Domain\Calculo\EnteroExacto;

final readonly class PlatoVendido
{
    public int $contribucionCent;

    public function __construct(
        public int $productoId,
        public int $categoriaId,
        public int $unidadesMil,
        public int $ventaNetaCent,
        public int $costoCent,
    ) {
        CosteoInvalido::si($unidadesMil < 0, MotivoDeCosteoInvalido::CantidadInvalida);
        CosteoInvalido::si($ventaNetaCent < 0 || $costoCent < 0, MotivoDeCosteoInvalido::ImporteNegativo);
        CosteoInvalido::si(
            $unidadesMil === 0 && ($ventaNetaCent > 0 || $costoCent > 0),
            MotivoDeCosteoInvalido::ImporteSinUnidades,
        );
        $this->contribucionCent = EnteroExacto::sumar($ventaNetaCent, -$costoCent);
    }
}
