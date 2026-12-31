<?php

namespace Pos\Infrastructure\Reportes;

use Carbon\CarbonInterface;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Reportes\Proporcion;
use stdClass;

final class ImpactoDelSistema
{
    public const int DIAS = 30;

    private const string MEDICIONES = <<<'SQL'
        with pedido as materialized (
            select :empresa::bigint as empresa, :local::bigint as local_id, :ahora::timestamptz as ahora, :dias::int as dias
        ), lugar as materialized (
            select l.id, l.hora_corte::interval as corte, e.zona_horaria as zona,
                (((select ahora from pedido) at time zone e.zona_horaria) - l.hora_corte::interval)::date as hoy,
                (select min(v.dia_operativo) from venta v where v.tenant_id = l.tenant_id and v.local_id = l.id and v.estado <> 'abierta') as inicio
            from local l join empresa e on e.id = l.tenant_id
            where l.tenant_id = (select empresa from pedido)
                and ((select local_id from pedido) is null or l.id = (select local_id from pedido))
        ), tramo as materialized (
            select id as local_id, corte, zona, 'base' as momento, inicio as desde, inicio + (select dias from pedido) - 1 as hasta from lugar where inicio is not null
            union all
            select id, corte, zona, 'ahora', greatest(inicio + (select dias from pedido), hoy - (select dias from pedido) + 1), hoy
            from lugar where inicio + (select dias from pedido) <= hoy
        ), cuenta as (
            select tramo.momento, v.id, v.dia_operativo, v.abierta_en, v.estado
            from tramo join venta v on v.tenant_id = (select empresa from pedido) and v.local_id = tramo.local_id
                and v.dia_operativo between tramo.desde and tramo.hasta
        ), linea as (
            select c.momento, c.estado, d.cantidad_mil, d.costo_unit_mc, d.anulado_en,
                d.enviado_cocina_en is not null or exists (
                    select from item_anulacion a where a.tenant_id = d.tenant_id and a.venta_detalle_id = d.id and a.despues_de_enviar
                ) as enviada,
                exists (
                    select from item_anulacion a
                    where a.tenant_id = d.tenant_id and a.venta_detalle_id = d.id and a.despues_de_enviar and a.causa = 'error_comanda'
                ) as error
            from cuenta c
            join venta_detalle d on d.tenant_id = (select empresa from pedido) and d.venta_id = c.id and d.dia_operativo = c.dia_operativo
        )
        select 'toma_de_pedido' as clave, momento, sum(extract(epoch from primera - abierta_en))::bigint as parte, count(*) as total
        from cuenta cross join lateral (
            select min(k.enviada_en) as primera from comanda k
            where k.tenant_id = (select empresa from pedido) and k.venta_id = cuenta.id and not k.es_anulacion
        ) comandas where primera >= abierta_en group by momento
        union all
        select 'errores_de_comanda', momento, count(*) filter (where error), count(*) from linea where enviada group by momento
        union all
        select 'items_por_cuenta', cuentas.momento, coalesce(items.cantidad, 0)::bigint, cuentas.cantidad
        from (select momento, count(*) as cantidad from cuenta where estado = 'cobrada' group by momento) cuentas
        left join (select momento, sum(cantidad_mil) as cantidad from linea where estado = 'cobrada' and anulado_en is null group by momento) items
            on items.momento = cuentas.momento
        union all
        select 'cierre_de_caja', tramo.momento, sum(extract(epoch from t.cerrado_en - a.declarado_en))::bigint, count(*)
        from tramo
        join turno_caja t on t.tenant_id = (select empresa from pedido) and t.local_id = tramo.local_id and t.dia_operativo between tramo.desde and tramo.hasta
        join arqueo_declaracion a on a.tenant_id = t.tenant_id and a.turno_id = t.id and a.numero = 1
        where t.cerrado_en >= a.declarado_en group by tramo.momento
        union all
        select 'merma_de_almacen', insumos.momento, coalesce(merma.costo_cent, 0)::bigint, insumos.costo_cent
        from (
            select momento, round(sum(round(cantidad_mil::numeric * costo_unit_mc / 1000)) / 1000)::bigint as costo_cent
            from linea where estado = 'cobrada' and anulado_en is null group by momento
        ) insumos
        left join (
            select tramo.momento, sum(m.costo_cent) as costo_cent
            from tramo join merma m on m.tenant_id = (select empresa from pedido) and m.local_id = tramo.local_id and m.clase = 'almacen'
                and ((m.ocurrido_en at time zone tramo.zona) - tramo.corte)::date between tramo.desde and tramo.hasta
            group by tramo.momento
        ) merma on merma.momento = insumos.momento
        SQL;

    private const string AVANCE = <<<'SQL'
        select count(*) as locales, count(*) filter (where dias > :base::int) as listos, coalesce(max(dias), 0) as dias
        from (
            select (((:ahora::timestamptz at time zone e.zona_horaria) - l.hora_corte::interval)::date - min(v.dia_operativo)) + 1 as dias
            from local l
            join empresa e on e.id = l.tenant_id
            join venta v on v.tenant_id = l.tenant_id and v.local_id = l.id and v.estado <> 'abierta'
            where l.tenant_id = :empresa and (:local::bigint is null or l.id = :local2::bigint)
            group by l.id, l.hora_corte, e.zona_horaria
        ) inicio
        SQL;

    /** @return array<string, mixed> */
    public static function medir(?int $localId, CarbonInterface $ahora): array
    {
        $empresa = Tenancy::actual();
        $avance = DB::selectOne(self::AVANCE, [
            'base' => self::DIAS, 'ahora' => $ahora->toIso8601String(), 'empresa' => $empresa, 'local' => $localId, 'local2' => $localId,
        ]);
        $mediciones = collect(DB::select(self::MEDICIONES, [
            'empresa' => $empresa, 'local' => $localId, 'ahora' => $ahora->toIso8601String(), 'dias' => self::DIAS,
        ]))->groupBy('clave');

        return [
            'estado' => match (true) {
                $avance->locales === 0 => 'sin_ventas',
                $avance->listos === 0 => 'midiendo',
                default => 'comparable',
            },
            'dias_de_base' => self::DIAS,
            'dias_medidos' => min(self::DIAS, $avance->dias),
            'indicadores' => array_map(function (string $clave) use ($mediciones): array {
                $momentos = $mediciones->get($clave)?->keyBy('momento');

                return ['clave' => $clave, 'base' => self::valor($clave, $momentos?->get('base')), 'ahora' => self::valor($clave, $momentos?->get('ahora'))];
            }, ['toma_de_pedido', 'errores_de_comanda', 'items_por_cuenta', 'cierre_de_caja', 'merma_de_almacen']),
        ];
    }

    private static function valor(string $clave, ?stdClass $medicion): ?int
    {
        return match (true) {
            $medicion === null => null,
            in_array($clave, ['errores_de_comanda', 'merma_de_almacen'], true) => Proporcion::enPuntosBasicos($medicion->parte, $medicion->total),
            default => Proporcion::promedio($medicion->parte, $medicion->total),
        };
    }
}
