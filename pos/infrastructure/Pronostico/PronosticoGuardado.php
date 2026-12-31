<?php

namespace Pos\Infrastructure\Pronostico;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Pronostico\VentaDeHora;
use Pos\Domain\Pronostico\VentaPrevista;

final class PronosticoGuardado
{
    /** @param  list<VentaPrevista>  $dias */
    public static function guardar(int $localId, string $desde, string $hasta, array $dias): void
    {
        $lugar = ['tenant_id' => Tenancy::actual(), 'local_id' => $localId];
        $franjas = array_merge(...array_map(fn (VentaPrevista $dia): array => $dia->franjas, $dias));
        DB::transaction(function () use ($lugar, $desde, $hasta, $franjas): void {
            DB::table('pronostico')->where($lugar)->whereBetween('fecha', [$desde, $hasta])
                ->update(['venta_neta_cent' => 0, 'cuentas' => 0, 'generado_en' => DB::raw('now()')]);
            DB::table('pronostico')->upsert(array_map(fn (VentaDeHora $franja): array => [
                ...$lugar, 'fecha' => $franja->dia, 'franja' => $franja->hora, 'venta_neta_cent' => $franja->ventaNetaCent, 'cuentas' => $franja->cuentas,
            ], $franjas), ['tenant_id', 'local_id', 'fecha', 'franja'], ['venta_neta_cent', 'cuentas']);
        });
    }
}
