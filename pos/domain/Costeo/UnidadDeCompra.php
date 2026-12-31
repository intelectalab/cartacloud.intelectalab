<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

use Pos\Domain\Calculo\EnteroExacto;

final readonly class UnidadDeCompra
{
    public function __construct(public int $factorConversion)
    {
        CosteoInvalido::si($factorConversion <= 0, MotivoDeCosteoInvalido::FactorInvalido);
    }

    public function cantidadDeConsumoMil(int $cantidadCompraMil): int
    {
        CosteoInvalido::si($cantidadCompraMil <= 0, MotivoDeCosteoInvalido::CantidadInvalida);

        return EnteroExacto::multiplicar($cantidadCompraMil, $this->factorConversion);
    }

    public function costoDeConsumoMc(int $costoCompraCent): int
    {
        CosteoInvalido::si($costoCompraCent < 0, MotivoDeCosteoInvalido::ImporteNegativo);

        return Costo::dividir(
            EnteroExacto::multiplicar($costoCompraCent, Costo::MILESIMOS_POR_CENTIMO),
            $this->factorConversion,
        );
    }
}
