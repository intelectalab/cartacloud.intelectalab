<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

use Pos\Domain\Calculo\EnteroExacto;

final readonly class VentaNeta
{
    /** @param  list<ImporteDeVenta>  $importes */
    public static function calcular(array $importes): int
    {
        return EnteroExacto::sumar(...array_map(
            fn (ImporteDeVenta $importe) => $importe->concepto->esVentaNeta() ? $importe->totalCent - $importe->igvCent : 0,
            $importes,
        ));
    }
}
