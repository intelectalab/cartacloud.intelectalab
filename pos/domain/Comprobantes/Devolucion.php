<?php

declare(strict_types=1);

namespace Pos\Domain\Comprobantes;

use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Calculo\Redondeo;

final readonly class Devolucion
{
    private const int PUNTOS_BASICOS_POR_ENTERO = 10000;

    /** @param  non-empty-list<LineaDevuelta>  $lineas */
    private function __construct(public array $lineas, public bool $completa, public int $recargoCent, public int $icbperCent) {}

    /**
     * @param  list<LineaPorDevolver>  $lineas
     * @param  array<int, int>  $pedido
     */
    public static function de(array $lineas, array $pedido, int $recargoCent, int $recargoDevueltoCent, int $icbperCent): self
    {
        $devueltas = [];
        $completa = true;
        $conocidas = [];
        foreach ($lineas as $linea) {
            $conocidas[] = $linea->orden;
            $cantidad = $pedido === [] ? $linea->quedaMil() : ($pedido[$linea->orden] ?? 0);
            if ($cantidad < 0 || $cantidad > $linea->quedaMil()) {
                throw new DevolucionInvalida('Se pide devolver más de lo que queda.');
            }
            $completa = $completa && $cantidad === $linea->quedaMil();
            if ($cantidad > 0) {
                $devueltas[] = self::parte($linea, $cantidad);
            }
        }
        if ($devueltas === [] || array_diff(array_keys($pedido), $conocidas) !== []) {
            throw new DevolucionInvalida('No queda nada por devolver.');
        }
        $quedaDeRecargo = $recargoCent - $recargoDevueltoCent;
        $consumo = array_sum(array_map(fn (LineaPorDevolver $linea): int => $linea->totalCent(), $lineas));
        $devuelto = array_sum(array_map(fn (LineaDevuelta $linea): int => $linea->totalCent(), $devueltas));

        return new self(
            $devueltas,
            $completa,
            $completa || $consumo === 0
                ? $quedaDeRecargo
                : min($quedaDeRecargo, Redondeo::dividir(EnteroExacto::multiplicar($recargoCent, $devuelto), $consumo)),
            $completa ? $icbperCent : 0,
        );
    }

    private static function parte(LineaPorDevolver $linea, int $cantidadMil): LineaDevuelta
    {
        if ($cantidadMil === $linea->quedaMil()) {
            return new LineaDevuelta($linea->orden, $cantidadMil, $linea->valorVentaCent - $linea->devueltoValorCent, $linea->igvCent - $linea->devueltoIgvCent);
        }
        $total = min(
            $linea->quedaCent(),
            Redondeo::dividir(EnteroExacto::multiplicar($linea->totalCent(), $cantidadMil), $linea->cantidadMil),
        );
        $valor = Redondeo::dividir(
            EnteroExacto::multiplicar($total, self::PUNTOS_BASICOS_POR_ENTERO),
            EnteroExacto::sumar(self::PUNTOS_BASICOS_POR_ENTERO, $linea->tasaBp),
        );
        if ($total <= 0) {
            throw new DevolucionInvalida('La parte devuelta no tiene importe.');
        }

        return new LineaDevuelta($linea->orden, $cantidadMil, $valor, $total - $valor);
    }
}
