<?php

declare(strict_types=1);

namespace Pos\Domain\Comercial;

use Pos\Domain\Calculo\CalculoInvalido;
use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Calculo\MotivoDeRechazo;
use Pos\Domain\Calculo\Redondeo;

final readonly class LineaPromocionable
{
    private const int MILESIMAS_POR_UNIDAD = 1000;

    public int $importeCent;

    public function __construct(
        public int $productoId,
        public int $categoriaId,
        public int $precioUnitCent,
        public int $extrasCent,
        public int $cantidadMil,
        public int $descuentoManualCent,
        public string $agregadaEn,
    ) {
        if ($cantidadMil <= 0) {
            throw new CalculoInvalido(MotivoDeRechazo::CantidadInvalida);
        }
        if ($precioUnitCent < 0 || $extrasCent < 0 || $descuentoManualCent < 0 || $extrasCent > $precioUnitCent) {
            throw new CalculoInvalido(MotivoDeRechazo::ImporteNegativo);
        }
        $this->importeCent = Redondeo::dividir(EnteroExacto::multiplicar($precioUnitCent, $cantidadMil), self::MILESIMAS_POR_UNIDAD);
        if ($descuentoManualCent > $this->importeCent) {
            throw new CalculoInvalido(MotivoDeRechazo::DescuentoExcedeImporte);
        }
    }

    public function sinExtrasCent(): int
    {
        return $this->precioUnitCent - $this->extrasCent;
    }

    public function unidades(): int
    {
        return $this->cantidadMil % self::MILESIMAS_POR_UNIDAD === 0 ? intdiv($this->cantidadMil, self::MILESIMAS_POR_UNIDAD) : 0;
    }
}
