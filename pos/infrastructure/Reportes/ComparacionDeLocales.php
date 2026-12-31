<?php

namespace Pos\Infrastructure\Reportes;

use Pos\Domain\Reportes\TotalesDeVenta;
use stdClass;

final class ComparacionDeLocales
{
    private const string AUDITORIAS = 'with '.HechosDeVenta::PEDIDO.<<<'SQL'

        select e.local_id, round(avg(e.puntaje_bp))::int as puntaje_bp
        from checklist_ejecucion e
        join lugar on lugar.id = e.local_id
        join checklist_plantilla p on p.tenant_id = e.tenant_id and p.id = e.plantilla_id and p.momento = 'auditoria'
        where e.tenant_id = (select empresa from pedido) and e.firmado_en is not null and e.puntaje_bp is not null
            and ((e.firmado_en at time zone lugar.zona) - lugar.corte)::date between (select desde from pedido) and (select hasta from pedido)
        group by e.local_id
        SQL;

    private const string LOCALES = 'with '.HechosDeVenta::PEDIDO.<<<'SQL'

        select l.id, l.nombre, l.activo, l.meta_insumos_bp from local l
        where l.tenant_id = (select empresa from pedido) order by l.nombre, l.id
        SQL;

    /** @return array{venta_neta_cent: int, ve_costos: bool, locales: list<array{local_id: int, nombre: string, venta_neta_cent: int, cuentas: int, ticket_promedio_cent: int|null, costo_insumos_bp: int|null, meta_insumos_bp: int|null, auditoria_bp: int|null}>} */
    public static function de(Periodo $periodo, bool $veCostos): array
    {
        $ventas = VentasDelPeriodo::de($periodo);
        $porLocal = $ventas->por('local');
        $auditorias = collect(HechosDeVenta::ejecutar(self::AUDITORIAS, $periodo))->pluck('puntaje_bp', 'local_id');
        $locales = collect(HechosDeVenta::ejecutar(self::LOCALES, $periodo))
            ->filter(fn (stdClass $local): bool => $local->activo || $porLocal->has($local->id));

        return [
            'venta_neta_cent' => $ventas->total()->ventaNetaCent,
            've_costos' => $veCostos,
            'locales' => array_values($locales->map(function (stdClass $local) use ($porLocal, $auditorias, $veCostos): array {
                $totales = $porLocal->get($local->id) ?? new TotalesDeVenta;

                return [
                    'local_id' => $local->id,
                    'nombre' => $local->nombre,
                    'venta_neta_cent' => $totales->ventaNetaCent,
                    'cuentas' => $totales->cuentas,
                    'ticket_promedio_cent' => $totales->ticketCent,
                    'costo_insumos_bp' => $veCostos ? $totales->costoDeInsumosBp : null,
                    'meta_insumos_bp' => $local->meta_insumos_bp,
                    'auditoria_bp' => $auditorias->get($local->id),
                ];
            })->all()),
        ];
    }
}
