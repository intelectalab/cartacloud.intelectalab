<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Calculo\Redondeo;

final readonly class Costo
{
    public const int MILESIMOS_POR_CENTIMO = 1000;

    private const int MILESIMAS_POR_UNIDAD = 1000;

    public static function deCantidad(int $cantidadMil, int $costoUnitMc): int
    {
        CosteoInvalido::si($costoUnitMc < 0, MotivoDeCosteoInvalido::ImporteNegativo);

        return self::dividir(EnteroExacto::multiplicar($cantidadMil, $costoUnitMc), self::MILESIMAS_POR_UNIDAD);
    }

    public static function enCentimos(int $costoMc): int
    {
        return self::dividir($costoMc, self::MILESIMOS_POR_CENTIMO);
    }

    public static function dividir(int $numerador, int $divisor): int
    {
        return $numerador < 0 ? -Redondeo::dividir(-$numerador, $divisor) : Redondeo::dividir($numerador, $divisor);
    }
}
