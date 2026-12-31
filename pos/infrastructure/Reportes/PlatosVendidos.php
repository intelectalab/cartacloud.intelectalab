<?php

namespace Pos\Infrastructure\Reportes;

use Illuminate\Support\Collection;
use Pos\Domain\Reportes\TotalesDeVenta;

final class PlatosVendidos
{
    public const string LINEAS = <<<'SQL'
        , linea as (
            select h.signo, h.dia, h.local_id, d.es_cortesia, d.producto_id, d.nombre, d.agregado_en, d.total_cent, d.igv_cent, d.cantidad_mil,
                round(d.cantidad_mil::numeric * d.costo_unit_mc / 1000) as costo_mc,
                case when d.costo_unit_mc = 0 then d.valor_venta_cent else 0 end as sin_costo_cent
            from hecho h
            join venta_detalle d on d.tenant_id = (select empresa from pedido) and d.venta_id = h.id and d.dia_operativo = h.dia_operativo
            where d.anulado_en is null
            union all
            select signo, dia, local_id, false, null, 'Notas de crédito', momento, consumo_cent, igv_cent, 0, 0, consumo_cent - igv_cent from nota
        )
        SQL;

    private const string PLATOS = self::LINEAS.<<<'SQL'

        select coalesce(producto_id::text, nombre) as clave, producto_id, signo,
            (array_agg(nombre order by agregado_en desc, nombre desc))[1] as nombre,
            sum(total_cent)::bigint as consumo_cent, sum(igv_cent)::bigint as igv_cent, sum(cantidad_mil)::bigint as unidades_mil,
            sum(costo_mc)::bigint as costo_mc, sum(sin_costo_cent)::bigint as sin_costo_cent
        from linea
        group by coalesce(producto_id::text, nombre), producto_id, signo
        SQL;

    /** @return Collection<int, array{producto_id: int|null, nombre: string, totales: TotalesDeVenta}> */
    public static function de(Periodo $periodo): Collection
    {
        return collect(HechosDeVenta::consultar(self::PLATOS, $periodo))
            ->groupBy('clave')
            ->map(fn (Collection $filas): array => [
                'producto_id' => self::id($filas->firstOrFail()->producto_id),
                'nombre' => (string) $filas->firstOrFail()->nombre,
                'totales' => VentasDelPeriodo::totales($filas),
            ])
            ->reject(fn (array $plato): bool => $plato['totales']->vacio() && $plato['totales']->unidadesMil === 0)
            ->sortBy([
                fn (array $a, array $b): int => $b['totales']->ventaNetaCent <=> $a['totales']->ventaNetaCent,
                fn (array $a, array $b): int => $a['nombre'] <=> $b['nombre'],
            ])
            ->values();
    }

    private static function id(?int $productoId): ?int
    {
        return $productoId;
    }
}
