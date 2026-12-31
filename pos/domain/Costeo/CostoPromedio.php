<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

use Pos\Domain\Calculo\EnteroExacto;

final readonly class CostoPromedio
{
    public static function alEntrar(Existencia $previa, int $entradaMil, int $costoEntradaMc): Existencia
    {
        CosteoInvalido::si($entradaMil <= 0, MotivoDeCosteoInvalido::CantidadInvalida);
        $cantidad = EnteroExacto::sumar($previa->cantidadMil, $entradaMil);
        if ($previa->cantidadMil <= 0) {
            return new Existencia($cantidad, $costoEntradaMc);
        }

        CosteoInvalido::si($costoEntradaMc < 0, MotivoDeCosteoInvalido::ImporteNegativo);
        $valor = EnteroExacto::sumar(
            EnteroExacto::multiplicar($previa->cantidadMil, $previa->costoPromedioMc),
            EnteroExacto::multiplicar($entradaMil, $costoEntradaMc),
        );

        return new Existencia($cantidad, Costo::dividir($valor, $cantidad));
    }
}
