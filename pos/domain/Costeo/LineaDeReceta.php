<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

use Pos\Domain\Calculo\EnteroExacto;

final readonly class LineaDeReceta
{
    public const int RENDIMIENTO_COMPLETO_BP = 10000;

    private const int MILESIMAS_POR_TANDA = 1000;

    public function __construct(
        public int $insumoId,
        public bool $esPreparacion,
        public int $cantidadNetaMil,
        public int $rendimientoBp,
        public int $costoUnitMc,
    ) {
        CosteoInvalido::si($cantidadNetaMil <= 0, MotivoDeCosteoInvalido::CantidadInvalida);
        CosteoInvalido::si(
            $rendimientoBp <= 0 || $rendimientoBp > self::RENDIMIENTO_COMPLETO_BP,
            MotivoDeCosteoInvalido::RendimientoInvalido,
        );
        CosteoInvalido::si($costoUnitMc < 0, MotivoDeCosteoInvalido::ImporteNegativo);
    }

    public function porTandas(int $tandasMil): self
    {
        CosteoInvalido::si($tandasMil <= 0, MotivoDeCosteoInvalido::CantidadInvalida);

        return new self(
            $this->insumoId,
            $this->esPreparacion,
            Costo::dividir(EnteroExacto::multiplicar($this->cantidadNetaMil, $tandasMil), self::MILESIMAS_POR_TANDA),
            $this->rendimientoBp,
            $this->costoUnitMc,
        );
    }
}
