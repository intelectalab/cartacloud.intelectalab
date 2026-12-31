<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

use Pos\Domain\Calculo\EnteroExacto;

final readonly class Margen
{
    private const int PUNTOS_BASICOS_POR_ENTERO = 10000;

    private function __construct(
        public int $contribucionMc,
        public int $contribucionCent,
        public ?int $margenBp,
    ) {}

    public static function calcular(int $valorVentaCent, int $costoMc): self
    {
        CosteoInvalido::si($valorVentaCent < 0 || $costoMc < 0, MotivoDeCosteoInvalido::ImporteNegativo);
        $valorVentaMc = EnteroExacto::multiplicar($valorVentaCent, Costo::MILESIMOS_POR_CENTIMO);
        $contribucion = EnteroExacto::sumar($valorVentaMc, -$costoMc);

        return new self(
            $contribucion,
            Costo::enCentimos($contribucion),
            $valorVentaMc === 0 ? null : Costo::dividir(
                EnteroExacto::multiplicar($contribucion, self::PUNTOS_BASICOS_POR_ENTERO),
                $valorVentaMc,
            ),
        );
    }
}
