<?php

namespace Pos\Infrastructure\Suscripcion;

use Core\Auth\Tenancy\Tenancy;
use Core\Billing\EstadoDeSuscripcion;
use Illuminate\Support\Facades\DB;

final readonly class NumerosDeEmpresa
{
    private const string NUMEROS = <<<'SQL'
        with pedido as materialized (
            select e.id as empresa, e.zona_horaria as zona, :mes::date as desde, (:mes2::date + interval '1 month')::date as hasta,
                e.estado_suscripcion, e.mensualidad_cent, e.creado_en, coalesce(e.firmada_en, (e.creado_en at time zone e.zona_horaria)::date) as firma
            from empresa e where e.id = :empresa
        ), emitido as materialized (
            select c.local_id, c.tipo, c.estado
            from comprobante c join pedido on c.tenant_id = pedido.empresa
            join local l on l.tenant_id = c.tenant_id and l.id = c.local_id
            where c.emitido_en >= pedido.desde - 1 and c.emitido_en < pedido.hasta + 3
                and ((c.emitido_en at time zone pedido.zona) - l.hora_corte::interval)::date >= pedido.desde
                and ((c.emitido_en at time zone pedido.zona) - l.hora_corte::interval)::date < pedido.hasta
        ), cambio as materialized (
            select s.id, s.estado, s.mensualidad_cent, (s.creado_en at time zone pedido.zona)::date as dia,
                lag(s.estado) over (order by s.id) as anterior
            from suscripcion_cambio s join pedido on s.tenant_id = pedido.empresa
        ), cierre as (
            select estado, mensualidad_cent from cambio where dia < (select hasta from pedido) order by id desc limit 1
        ), arranque as (
            select min((t.cerrado_en at time zone pedido.zona)::date) as dia
            from turno_caja t join pedido on t.tenant_id = pedido.empresa where t.cerrado_en is not null
        )
        select (select count(distinct local_id) from emitido where tipo in ('01', '03')) as activos,
            (select count(*) from emitido where estado = 'rechazado') as rechazados,
            (select count(distinct v.local_id) from venta v
                join venta_detalle d on d.tenant_id = v.tenant_id and d.venta_id = v.id and d.dia_operativo = v.dia_operativo
                where v.tenant_id = pedido.empresa and v.estado = 'cobrada' and v.dia_operativo >= pedido.desde and v.dia_operativo < pedido.hasta
                    and d.anulado_en is null and d.costo_unit_mc > 0) as con_costeo,
            case when exists (select from cambio where estado = 'baja' and anterior is distinct from 'baja' and dia >= pedido.desde and dia < pedido.hasta)
                then (select count(*) from local l where l.tenant_id = pedido.empresa and exists (
                    select from comprobante c where c.tenant_id = l.tenant_id and c.local_id = l.id and c.tipo in ('01', '03')
                )) else 0 end as se_fueron,
            case when arranque.dia >= pedido.desde and arranque.dia < pedido.hasta then greatest(arranque.dia - pedido.firma, 0) end as puesta_en_marcha,
            case when pedido.firma < pedido.hasta then coalesce((select estado from cierre), pedido.estado_suscripcion) end as estado,
            case when exists (select from cierre) then (select mensualidad_cent from cierre) else pedido.mensualidad_cent end as mensualidad_cent
        from pedido cross join arranque
        SQL;

    private function __construct(
        public int $activos,
        public int $rechazados,
        public int $conCosteo,
        public int $seFueron,
        public ?int $puestaEnMarcha,
        public bool $paga,
        public ?int $mensualidadCent,
    ) {}

    public static function delMes(string $primerDia): self
    {
        $fila = DB::selectOne(self::NUMEROS, ['empresa' => Tenancy::actual(), 'mes' => $primerDia, 'mes2' => $primerDia]);

        return new self(
            $fila->activos, $fila->rechazados, $fila->con_costeo, $fila->se_fueron, $fila->puesta_en_marcha,
            $fila->estado !== null && EstadoDeSuscripcion::from($fila->estado)->paga(), $fila->mensualidad_cent,
        );
    }
}
