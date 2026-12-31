<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

use Pos\Domain\Calculo\EnteroExacto;

final readonly class ConteoFisico
{
    public static function comparar(int $contadoMil, int $teoricoMil, int $costoUnitMc): DiferenciaDeConteo
    {
        CosteoInvalido::si($contadoMil < 0, MotivoDeCosteoInvalido::CantidadInvalida);
        $diferencia = EnteroExacto::sumar($contadoMil, -$teoricoMil);
        $valor = Costo::deCantidad($diferencia, $costoUnitMc);

        return new DiferenciaDeConteo($diferencia, $costoUnitMc, $valor, Costo::enCentimos($valor));
    }

    public static function ajustar(DiferenciaDeConteo $diferencia, string $causa): ?AjusteDeConteo
    {
        if ($diferencia->cantidadMil === 0) {
            return null;
        }

        $causa = trim($causa);
        CosteoInvalido::si($causa === '', MotivoDeCosteoInvalido::CausaRequerida);

        return new AjusteDeConteo($diferencia->cantidadMil, $diferencia->costoUnitMc, $causa);
    }
}
