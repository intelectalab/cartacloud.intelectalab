<?php

declare(strict_types=1);

namespace Pos\Domain\Comercial;

use Pos\Domain\Calculo\EnteroExacto;

final readonly class RepartoDeMonto
{
    /**
     * @param  array<int, int>  $pesos
     * @return array<int, int>
     */
    public static function segunPesos(int $montoCent, array $pesos): array
    {
        $total = EnteroExacto::sumar(...array_values($pesos));
        $acumulado = 0;
        $repartido = 0;
        $partes = [];
        foreach ($pesos as $posicion => $peso) {
            $acumulado += $peso;
            $hasta = $total === 0 ? 0 : intdiv(EnteroExacto::multiplicar($acumulado, $montoCent), $total);
            $partes[$posicion] = $hasta - $repartido;
            $repartido = $hasta;
        }

        return $partes;
    }
}
