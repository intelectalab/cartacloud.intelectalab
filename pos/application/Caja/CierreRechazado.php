<?php

namespace Pos\Application\Caja;

use Core\Api\Problema;
use Pos\Domain\Caja\CuentaPorCobrar;
use Pos\Domain\Caja\ImpedimentoDeCierre;
use Pos\Domain\Caja\ImpedimentosPrevios;

final readonly class CierreRechazado
{
    private const int CUENTAS_EN_EL_MENSAJE = 5;

    public static function porPendientes(ImpedimentosPrevios $previos): Problema
    {
        $detalle = [];
        $adicionales = [];
        if ($previos->cuentasPorCobrar !== []) {
            $detalle[] = 'Cobra o anula estas cuentas: '.self::nombrar($previos->cuentasPorCobrar).'.';
            $adicionales['ventas_por_cobrar'] = array_map(fn (CuentaPorCobrar $cuenta): array => [
                'venta_id' => $cuenta->ventaId, 'mesa' => $cuenta->mesa,
                'numero_pedido' => $cuenta->numeroPedido, 'total_cent' => $cuenta->totalCent,
            ], $previos->cuentasPorCobrar);
        }
        if ($previos->colaPendiente > 0) {
            $operaciones = $previos->colaPendiente === 1 ? 'Falta enviar 1 operación' : "Faltan enviar $previos->colaPendiente operaciones";
            $detalle[] = "$operaciones de este equipo. Espera a que termine y vuelve a cerrar.";
            $adicionales['cola_pendiente'] = $previos->colaPendiente;
        }

        return new Problema($previos->impedimentos[0], 409, 'Todavía no puedes cerrar el turno', implode(' ', $detalle), adicionales: $adicionales);
    }

    public static function porSegundaDeclaracion(): Problema
    {
        return new Problema(
            ImpedimentoDeCierre::SegundaDeclaracionSinAutorizacion, 409, 'Necesitas autorización',
            'Ya viste la diferencia de este turno. Para declarar otra vez, pide autorización a tu supervisor.',
        );
    }

    /** @param  list<CuentaPorCobrar>  $cuentas */
    private static function nombrar(array $cuentas): string
    {
        $nombres = array_map(fn (CuentaPorCobrar $cuenta): string => $cuenta->mesa
            ?? ($cuenta->numeroPedido === null ? 'una venta sin mesa' : "pedido $cuenta->numeroPedido"), $cuentas);
        $resto = count($nombres) - self::CUENTAS_EN_EL_MENSAJE;

        return implode(', ', array_slice($nombres, 0, self::CUENTAS_EN_EL_MENSAJE)).($resto > 0 ? " y $resto más" : '');
    }
}
