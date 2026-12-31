<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Costeo\Costo;

final class MermaDePreparacion
{
    private const string PERDIDO = <<<'SQL'
        with pedido as (
            select :empresa::bigint as empresa, :local::bigint as local_id, coalesce(:desde::date, '-infinity') as desde, coalesce(:hasta::date, 'infinity') as hasta
        ), bodega as (
            select a.id from almacen a join pedido p on a.tenant_id = p.empresa and a.local_id = p.local_id
        ), linea as (
            select v.id as venta_id, v.dia_operativo, d.id as detalle_id, d.cantidad_mil, d.receta_version_id
            from pedido p
            join venta v on v.tenant_id = p.empresa and v.local_id = p.local_id and v.dia_operativo between p.desde and p.hasta and v.estado = 'cobrada'
            join venta_detalle d on d.tenant_id = v.tenant_id and d.venta_id = v.id and d.dia_operativo = v.dia_operativo and d.anulado_en is null
        ), plato as (
            select venta_id, dia_operativo, cantidad_mil::numeric as cantidad_mil, receta_version_id from linea
            union all
            select l.venta_id, l.dia_operativo, l.cantidad_mil::numeric * c.cantidad_mil / 1000, c.receta_version_id
            from linea l join venta_detalle_componente c on c.tenant_id = (select empresa from pedido) and c.venta_detalle_id = l.detalle_id
        ), vendido as (
            select u.venta_id, u.dia_operativo, r.insumo_id, sum(u.cantidad_mil * r.cantidad_neta_mil * (10000 - r.rendimiento_bp) / r.rendimiento_bp / 1000) as perdido_mil
            from plato u join receta_linea r on r.tenant_id = (select empresa from pedido) and r.receta_version_id = u.receta_version_id and r.rendimiento_bp < 10000
            group by u.venta_id, u.dia_operativo, r.insumo_id
        ), al_vender as (
            select v.perdido_mil * coalesce(
                (select m.costo_unit_mc from movimiento_inventario m
                    where m.tenant_id = (select empresa from pedido) and m.almacen_id in (select id from bodega) and m.insumo_id = v.insumo_id
                        and m.fecha = v.dia_operativo and m.tipo = 'venta' and m.origen_id = v.venta_id::text limit 1),
                (select s.costo_promedio_mc from insumo_stock s
                    where s.tenant_id = (select empresa from pedido) and s.almacen_id in (select id from bodega) and s.insumo_id = v.insumo_id limit 1), 0) as costo
            from vendido v
        ), al_producir as (
            select -usado.cantidad_mil::numeric * (10000 - r.rendimiento_bp) / 10000 * usado.costo_unit_mc as costo
            from pedido p
            join movimiento_inventario hecho on hecho.tenant_id = p.empresa and hecho.almacen_id in (select id from bodega)
                and hecho.tipo = 'produccion_entrada' and hecho.fecha between p.desde and p.hasta
            join movimiento_inventario usado on usado.tenant_id = p.empresa and usado.almacen_id = hecho.almacen_id
                and usado.tipo = 'produccion_salida' and usado.fecha = hecho.fecha and usado.origen_id = hecho.origen_id
            join lateral (
                select rv.id from receta_version rv join receta re on re.tenant_id = rv.tenant_id and re.id = rv.receta_id
                where rv.tenant_id = p.empresa and re.insumo_id = hecho.insumo_id and rv.vigente_desde <= hecho.creado_en
                order by rv.vigente_desde desc, rv.numero desc limit 1
            ) version on true
            join receta_linea r on r.tenant_id = p.empresa and r.receta_version_id = version.id and r.insumo_id = usado.insumo_id
        )
        select coalesce(round(sum(costo) / 1000), 0)::bigint from (select costo from al_vender union all select costo from al_producir) todo
        SQL;

    public static function costoCent(int $localId, ?string $desde, ?string $hasta): int
    {
        return Costo::enCentimos((int) DB::scalar(self::PERDIDO, ['empresa' => Tenancy::actual(), 'local' => $localId, 'desde' => $desde, 'hasta' => $hasta]));
    }
}
