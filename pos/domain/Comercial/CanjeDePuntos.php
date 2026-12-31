<?php

declare(strict_types=1);

namespace Pos\Domain\Comercial;

use Pos\Domain\Calculo\CalculoInvalido;
use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Calculo\MotivoDeRechazo;

final readonly class CanjeDePuntos
{
    /** @param  list<int>  $lineasCent */
    public static function calcular(int $puntos, int $valorPuntoCent, array $lineasCent, TratamientoDelCanje $tratamiento): CanjeCalculado
    {
        if ($puntos <= 0 || $valorPuntoCent <= 0) {
            throw new CalculoInvalido(MotivoDeRechazo::PuntosInvalidos);
        }
        $consumo = EnteroExacto::sumar(...$lineasCent);
        $monto = min(EnteroExacto::multiplicar($puntos, $valorPuntoCent), $consumo);
        $descuentos = match ($tratamiento) {
            TratamientoDelCanje::Descuento => RepartoDeMonto::segunPesos($monto, $lineasCent),
            TratamientoDelCanje::Pago => array_fill(0, count($lineasCent), 0),
        };

        return new CanjeCalculado(intdiv($monto + $valorPuntoCent - 1, $valorPuntoCent), $monto, array_values($descuentos), $consumo - $monto);
    }
}
