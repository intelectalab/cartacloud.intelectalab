<?php

namespace Pos\Infrastructure\Canales;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Canales\TiempoDeEspera;
use Pos\Infrastructure\Configuracion\Ambiente;
use Pos\Infrastructure\Configuracion\Mesa;

final class RotacionDeMesas
{
    /** @return array<int, int> */
    public static function mesasPorTramo(int $localId): array
    {
        $capacidades = Mesa::query()->where('activa', true)
            ->whereIn('ambiente_id', Ambiente::query()->select('id')->where('local_id', $localId)->where('activo', true))->pluck('capacidad');
        $mesas = [];
        foreach ($capacidades as $capacidad) {
            $tramo = TiempoDeEspera::tramo((int) $capacidad);
            $mesas[$tramo] = ($mesas[$tramo] ?? 0) + 1;
        }

        return $mesas;
    }

    /** @return array<int, int> */
    public static function minutosPorTramo(int $localId): array
    {
        $filas = DB::select(<<<'SQL'
            with atencion as (
                select coalesce(venta.comensales, mesa.capacidad) as personas,
                    extract(epoch from venta.cobrada_en - venta.abierta_en) / 60 as minutos
                from venta join mesa on mesa.tenant_id = venta.tenant_id and mesa.id = venta.mesa_id
                where venta.tenant_id = ? and venta.local_id = ? and venta.estado = 'cobrada'
                    and venta.dia_operativo >= current_date - ?::int and venta.cobrada_en is not null
            )
            select case when personas <= 2 then 0 when personas <= 4 then 1 when personas <= 6 then 2 else 3 end as tramo,
                ceil(percentile_cont(0.5) within group (order by minutos))::int as minutos
            from atencion where minutos between ? and ?
            group by 1 having count(*) >= ?
            SQL, [
            Tenancy::actual(), $localId, config()->integer('canales.rotacion.dias'), config()->integer('canales.rotacion.minutos_minimos'),
            config()->integer('canales.rotacion.minutos_maximos'), config()->integer('canales.rotacion.atenciones_minimas'),
        ]);

        return array_map(intval(...), array_column($filas, 'minutos', 'tramo'));
    }
}
