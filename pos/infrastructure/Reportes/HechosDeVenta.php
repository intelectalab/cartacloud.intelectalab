<?php

namespace Pos\Infrastructure\Reportes;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use stdClass;

final class HechosDeVenta
{
    public const string PEDIDO = <<<'SQL'
        pedido as materialized (
            select :empresa::bigint as empresa, :local::bigint as local_id, :desde::date as desde, :hasta::date as hasta
        ), lugar as materialized (
            select l.id, l.nombre, l.hora_corte::interval as corte, e.zona_horaria as zona
            from local l join empresa e on e.id = l.tenant_id
            where l.tenant_id = (select empresa from pedido)
                and ((select local_id from pedido) is null or l.id = (select local_id from pedido))
        )
        SQL;

    private const string HECHOS = self::PEDIDO.<<<'SQL'
        , cobrada as (
            select v.*, lugar.zona, lugar.corte, coalesce(v.cobrada_en, v.abierta_en) as cobro,
                case when v.estado = 'anulada' then ((v.anulado_en at time zone lugar.zona) - lugar.corte)::date end as dia_anulada
            from venta v join lugar on lugar.id = v.local_id
            where v.tenant_id = (select empresa from pedido)
                and (v.estado = 'cobrada' or v.estado = 'anulada' and v.cobrada_en is not null)
                and (v.dia_operativo between (select desde from pedido) and (select hasta from pedido)
                    or v.anulado_en >= (select desde - 1 from pedido) and v.anulado_en < (select hasta + 3 from pedido))
        ), hecho as (
            select 1 as signo, id, dia_operativo, dia_operativo as dia, cobro as momento, zona, local_id, canal,
                coalesce(mozo_id, cajero_id) as persona_id, recargo_cent, propina_cent, icbper_cent, envio_cent
            from cobrada
            where dia_operativo between (select desde from pedido) and (select hasta from pedido) and dia_anulada is distinct from dia_operativo
            union all
            select -1, id, dia_operativo, dia_anulada, anulado_en, zona, local_id, canal,
                coalesce(mozo_id, cajero_id), recargo_cent, propina_cent, icbper_cent, envio_cent
            from cobrada
            where dia_anulada between (select desde from pedido) and (select hasta from pedido) and dia_anulada <> dia_operativo
        ), nota as (
            select case when c.tipo = '07' then -1 else 1 end as signo, ((c.emitido_en at time zone lugar.zona) - lugar.corte)::date as dia,
                c.emitido_en as momento, lugar.zona, v.local_id, v.canal, coalesce(v.mozo_id, v.cajero_id) as persona_id,
                linea.consumo_cent, linea.igv_cent, linea.recargo_cent
            from comprobante c
            join lugar on lugar.id = c.local_id
            left join comprobante original on original.tenant_id = c.tenant_id and original.id = c.modifica_id
            join venta v on v.tenant_id = c.tenant_id and v.id = coalesce(c.venta_id, original.venta_id) and v.estado = 'cobrada'
            cross join lateral (
                select coalesce(sum(d.valor_venta_cent + d.igv_cent) filter (where not d.es_recargo_consumo), 0) as consumo_cent,
                    coalesce(sum(d.igv_cent) filter (where not d.es_recargo_consumo), 0) as igv_cent,
                    coalesce(sum(d.valor_venta_cent + d.igv_cent) filter (where d.es_recargo_consumo), 0) as recargo_cent
                from comprobante_detalle d where d.tenant_id = c.tenant_id and d.comprobante_id = c.id
            ) linea
            where c.tenant_id = (select empresa from pedido) and c.estado in ('emitido', 'enviado', 'aceptado', 'observado')
                and c.emitido_en >= (select desde - 1 from pedido) and c.emitido_en < (select hasta + 3 from pedido)
                and ((c.emitido_en at time zone lugar.zona) - lugar.corte)::date between (select desde from pedido) and (select hasta from pedido)
                and (c.tipo = '07' or c.tipo in ('01', '03') and exists (
                    select from comprobante devuelto
                    join comprobante devolucion on devolucion.tenant_id = devuelto.tenant_id and devolucion.modifica_id = devuelto.id
                    where devuelto.tenant_id = c.tenant_id and devuelto.venta_id = c.venta_id and devuelto.id <> c.id and devolucion.tipo = '07'
                        and devolucion.estado in ('emitido', 'enviado', 'aceptado', 'observado') and devolucion.emitido_en <= c.emitido_en
                ))
        )
        SQL;

    /** @return list<stdClass> */
    public static function consultar(string $consulta, Periodo $periodo): array
    {
        return self::ejecutar('with '.self::HECHOS.$consulta, $periodo);
    }

    /** @return list<stdClass> */
    public static function ejecutar(string $sql, Periodo $periodo): array
    {
        return array_values(DB::select($sql, [
            'empresa' => Tenancy::actual(), 'local' => $periodo->localId, 'desde' => $periodo->desde, 'hasta' => $periodo->hasta,
        ]));
    }
}
