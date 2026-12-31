<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

use Pos\Domain\Calculo\EnteroExacto;

final readonly class ConteoDeEfectivo
{
    /** @param  array<int, int>  $cantidadPorDenominacion */
    public static function total(array $cantidadPorDenominacion): int
    {
        $total = 0;
        foreach ($cantidadPorDenominacion as $denominacionCent => $cantidad) {
            if ($denominacionCent <= 0 || $cantidad < 0) {
                throw new CajaInvalida(MotivoDeCaja::MontoInvalido);
            }
            $total = EnteroExacto::sumar($total, EnteroExacto::multiplicar($denominacionCent, $cantidad));
        }

        return $total;
    }
}
