<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Costeo\Costo;
use Pos\Domain\Costeo\IngenieriaDeMenu;
use Pos\Domain\Costeo\MenuClasificado;
use Pos\Domain\Costeo\PlatoVendido;

final class MenuDelPeriodo
{
    private const string PLATOS = <<<'SQL'
        with vendido as (
            select d.producto_id, sum(d.cantidad_mil)::bigint as unidades_mil, sum(d.valor_venta_cent)::bigint as venta_neta_cent,
                sum(round(d.cantidad_mil::numeric * d.costo_unit_mc / 1000))::bigint as costo_mc
            from venta_detalle d
            join venta v on v.tenant_id = d.tenant_id and v.id = d.venta_id and v.dia_operativo = d.dia_operativo
            where d.tenant_id = :empresa and v.local_id = :local and v.estado = 'cobrada'
                and v.dia_operativo between :desde and :hasta and d.dia_operativo between :desde2 and :hasta2
                and d.anulado_en is null and not d.es_cortesia
            group by d.producto_id
        )
        select p.id, p.categoria_id, coalesce(vendido.unidades_mil, 0) as unidades_mil,
            coalesce(vendido.venta_neta_cent, 0) as venta_neta_cent, coalesce(vendido.costo_mc, 0) as costo_mc
        from producto p
        left join vendido on vendido.producto_id = p.id
        where p.tenant_id = :empresa2 and (vendido.producto_id is not null or p.activo and exists (
            select from precio
            join lista_precio l on l.tenant_id = precio.tenant_id and l.id = precio.lista_precio_id
            where precio.tenant_id = p.tenant_id and precio.producto_id = p.id and precio.anulado_en is null and (l.local_id is null or l.local_id = :local2)
                and precio.vigente_desde < ((:hasta3::date + 1)::timestamp at time zone 'America/Lima')
        ))
        order by p.id
        SQL;

    /** @return array<int, MenuClasificado> */
    public function porCategoria(int $localId, string $desde, string $hasta, ?int $popularidadBp = null): array
    {
        return IngenieriaDeMenu::porCategoria($this->platos($localId, $desde, $hasta), $popularidadBp ?? self::popularidadDe($localId));
    }

    public function deTodaLaCarta(int $localId, string $desde, string $hasta, ?int $popularidadBp = null): MenuClasificado
    {
        return IngenieriaDeMenu::clasificar($this->platos($localId, $desde, $hasta), $popularidadBp ?? self::popularidadDe($localId));
    }

    private static function popularidadDe(int $localId): int
    {
        return (int) DB::table('local')->where('tenant_id', Tenancy::actual())->where('id', $localId)->value('factor_popularidad_bp');
    }

    /** @return list<PlatoVendido> */
    private function platos(int $localId, string $desde, string $hasta): array
    {
        $empresa = Tenancy::actual();

        return array_values(array_map(function (object $fila): PlatoVendido {
            $datos = array_map(intval(...), (array) $fila);

            return new PlatoVendido(
                $datos['id'],
                $datos['categoria_id'],
                $datos['unidades_mil'],
                $datos['venta_neta_cent'],
                Costo::enCentimos($datos['costo_mc']),
            );
        }, DB::select(self::PLATOS, [
            'empresa' => $empresa, 'empresa2' => $empresa, 'local' => $localId, 'local2' => $localId,
            'desde' => $desde, 'desde2' => $desde, 'hasta' => $hasta, 'hasta2' => $hasta, 'hasta3' => $hasta,
        ])));
    }
}
