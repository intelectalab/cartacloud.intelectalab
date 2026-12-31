<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

use Pos\Domain\Calculo\EnteroExacto;

final readonly class EsperadoDelTurno
{
    /**
     * @param  list<Pago>  $pagos
     * @param  list<MovimientoDeCaja>  $movimientos
     * @return array<string, int>
     */
    public static function porForma(int $fondoCent, array $pagos, array $movimientos): array
    {
        CajaInvalida::siEsNegativo($fondoCent);

        $esperado = array_fill_keys(array_column(FormaDePago::cases(), 'value'), 0);
        $esperado[FormaDePago::Efectivo->value] = EnteroExacto::sumar(
            $fondoCent,
            ...array_map(fn (MovimientoDeCaja $movimiento) => $movimiento->efectoEnEfectivo(), $movimientos),
        );
        foreach ($pagos as $pago) {
            $esperado[$pago->forma->value] = EnteroExacto::sumar($esperado[$pago->forma->value], $pago->montoCent);
        }

        return $esperado;
    }
}
