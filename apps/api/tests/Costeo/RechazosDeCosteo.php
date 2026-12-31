<?php

namespace Tests\Costeo;

use Closure;
use Pos\Domain\Costeo\CosteoInvalido;

final class RechazosDeCosteo
{
    public static function de(Closure $calculo): ?string
    {
        try {
            $calculo();
        } catch (CosteoInvalido $error) {
            return $error->motivo->value;
        }

        return null;
    }
}
