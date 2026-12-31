<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

use Pos\Domain\Calculo\EnteroExacto;

final readonly class Cobro
{
    /** @param  list<Pago>  $pagos */
    public static function calcular(int $cuentaCent, array $pagos, ?int $efectivoRecibidoCent = null): CobroCalculado
    {
        CajaInvalida::siEsNegativo($cuentaCent, $efectivoRecibidoCent ?? 0);

        $propina = self::sumar($pagos, fn (Pago $pago) => $pago->esPropina);
        $consumo = self::sumar($pagos, fn (Pago $pago) => ! $pago->esPropina);
        if ($consumo !== $cuentaCent) {
            throw new CajaInvalida(MotivoDeCaja::PagosNoCuadran);
        }

        $efectivo = self::sumar($pagos, fn (Pago $pago) => $pago->forma === FormaDePago::Efectivo);

        return new CobroCalculado(
            $cuentaCent,
            $propina,
            EnteroExacto::sumar($consumo, $propina),
            self::vuelto($efectivo, $efectivoRecibidoCent),
        );
    }

    private static function vuelto(int $efectivoCent, ?int $recibidoCent): int
    {
        if ($efectivoCent === 0 && $recibidoCent !== null) {
            throw new CajaInvalida(MotivoDeCaja::RecibidoSinEfectivo);
        }
        if (($recibidoCent ?? 0) < $efectivoCent) {
            throw new CajaInvalida(MotivoDeCaja::EfectivoInsuficiente);
        }

        return EnteroExacto::sumar($recibidoCent ?? 0, -$efectivoCent);
    }

    /**
     * @param  list<Pago>  $pagos
     * @param  callable(Pago): bool  $elegir
     */
    private static function sumar(array $pagos, callable $elegir): int
    {
        return EnteroExacto::sumar(...array_map(
            fn (Pago $pago) => $elegir($pago) ? $pago->montoCent : 0,
            $pagos,
        ));
    }
}
