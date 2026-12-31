<?php

namespace Pos\Infrastructure\Reportes;

use Illuminate\Support\Collection;
use Pos\Domain\Reportes\SumaDeVentas;
use Pos\Domain\Reportes\TotalesDeVenta;
use stdClass;

final readonly class VentasDelPeriodo
{
    public const string FILAS = <<<'SQL'
        , fila as (
            select h.signo, h.dia, extract(hour from h.momento at time zone h.zona)::int as hora, h.local_id, h.canal, h.persona_id,
                linea.*, h.recargo_cent, h.propina_cent, h.icbper_cent, h.envio_cent, 1 as cuentas
            from hecho h
            cross join lateral (
                select coalesce(sum(d.total_cent), 0) as consumo_cent, coalesce(sum(d.igv_cent), 0) as igv_cent,
                    coalesce(sum(d.cantidad_mil), 0) as unidades_mil,
                    coalesce(sum(round(d.cantidad_mil::numeric * d.costo_unit_mc / 1000)), 0) as costo_mc,
                    coalesce(sum(d.valor_venta_cent) filter (where d.costo_unit_mc = 0), 0) as sin_costo_cent
                from venta_detalle d
                where d.tenant_id = (select empresa from pedido) and d.venta_id = h.id and d.dia_operativo = h.dia_operativo and d.anulado_en is null
            ) linea
            union all
            select signo, dia, extract(hour from momento at time zone zona)::int, local_id, canal, persona_id,
                consumo_cent, igv_cent, 0, 0, consumo_cent - igv_cent, recargo_cent, 0, 0, 0, 0
            from nota
        )
        SQL;

    private const string AGRUPADAS = self::FILAS.<<<'SQL'

        select case grouping(dia, hora, local_id, canal, persona_id)
                when 31 then 'total' when 15 then 'dia' when 23 then 'hora' when 27 then 'local' when 29 then 'canal' else 'persona'
            end as grupo, coalesce(dia::text, hora::text, local_id::text, canal, persona_id::text, '') as clave, signo,
            sum(consumo_cent)::bigint as consumo_cent, sum(igv_cent)::bigint as igv_cent, sum(recargo_cent)::bigint as recargo_cent,
            sum(propina_cent)::bigint as propina_cent, sum(icbper_cent)::bigint as icbper_cent, sum(envio_cent)::bigint as envio_cent,
            sum(cuentas)::bigint as cuentas, sum(unidades_mil)::bigint as unidades_mil, sum(costo_mc)::bigint as costo_mc,
            sum(sin_costo_cent)::bigint as sin_costo_cent
        from fila
        group by signo, grouping sets ((), (dia), (hora), (local_id), (canal), (persona_id))
        SQL;

    /** @param  Collection<array-key, Collection<array-key, TotalesDeVenta>>  $grupos */
    private function __construct(private Collection $grupos) {}

    public static function de(Periodo $periodo): self
    {
        return new self(collect(HechosDeVenta::consultar(self::AGRUPADAS, $periodo))
            ->groupBy('grupo')
            ->map(fn (Collection $filas) => $filas->groupBy('clave')->map(self::totales(...))));
    }

    public function total(): TotalesDeVenta
    {
        return $this->por('total')->first() ?? new TotalesDeVenta;
    }

    /** @return Collection<array-key, TotalesDeVenta> */
    public function por(string $grupo): Collection
    {
        return $this->grupos->get($grupo) ?? new Collection;
    }

    /** @param  Collection<int, stdClass>  $filas */
    public static function totales(Collection $filas): TotalesDeVenta
    {
        $sumas = $filas->keyBy('signo')->map(fn (stdClass $fila): SumaDeVentas => new SumaDeVentas(
            $fila->consumo_cent, $fila->igv_cent, $fila->recargo_cent ?? 0, $fila->propina_cent ?? 0, $fila->icbper_cent ?? 0,
            $fila->envio_cent ?? 0, $fila->cuentas ?? 0, $fila->unidades_mil, $fila->costo_mc, $fila->sin_costo_cent,
        ));

        return new TotalesDeVenta($sumas->get(1) ?? new SumaDeVentas, $sumas->get(-1) ?? new SumaDeVentas);
    }
}
