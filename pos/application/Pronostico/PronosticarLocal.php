<?php

namespace Pos\Application\Pronostico;

use Carbon\CarbonImmutable;
use Pos\Domain\Pronostico\Pronostico;
use Pos\Domain\Pronostico\VentaDeHora;
use Pos\Domain\Pronostico\VentaPrevista;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Pronostico\PronosticoGuardado;
use Pos\Infrastructure\Pronostico\VentasPorHora;
use Pos\Infrastructure\Suscripcion\Feriado;

final class PronosticarLocal
{
    public static function guardar(int $localId): void
    {
        $dias = self::dias($localId);
        if ($dias['previstos'] !== []) {
            PronosticoGuardado::guardar($localId, $dias['desde'], $dias['hasta'], $dias['previstos']);
        }
    }

    /** @return array<string, mixed> */
    public static function ver(int $localId): array
    {
        if (! PlanConPronostico::loIncluye()) {
            return ['estado' => 'no_incluido', 'dias_que_faltan' => null, 'dias' => []];
        }
        $dias = self::dias($localId);
        $feriados = Feriado::entre($dias['desde'], $dias['hasta']);

        return [
            'estado' => $dias['previstos'] === [] ? 'faltan_dias' : 'listo',
            'dias_que_faltan' => $dias['faltan'],
            'dias' => array_map(fn (VentaPrevista $dia): array => [
                'fecha' => $dia->dia, 'venta_neta_cent' => $dia->ventaNetaCent, 'cuentas' => $dia->cuentas,
                'feriado' => $feriados[$dia->dia] ?? null, 'feriado_sin_comparacion' => $dia->feriadoSinComparacion,
                'franjas' => array_map(fn (VentaDeHora $franja): array => [
                    'hora' => $franja->hora, 'venta_neta_cent' => $franja->ventaNetaCent, 'cuentas' => $franja->cuentas,
                ], $dia->franjas),
            ], $dias['previstos']),
        ];
    }

    /** @return array{desde: string, hasta: string, faltan: int, previstos: list<VentaPrevista>} */
    public static function dias(int $localId): array
    {
        $hoy = Calendario::diaOperativo($localId);
        $pronostico = new Pronostico(VentasPorHora::historia($localId, $hoy));
        $primero = CarbonImmutable::parse($hoy);
        $fechas = array_map(
            fn (int $dias): string => $primero->addDays($dias)->toDateString(),
            range(0, config()->integer('pronostico.dias_por_delante') - 1),
        );

        return [
            'desde' => $fechas[0],
            'hasta' => $fechas[count($fechas) - 1],
            'faltan' => $pronostico->diasQueFaltan(),
            'previstos' => array_values(array_filter(array_map($pronostico->para(...), $fechas))),
        ];
    }
}
