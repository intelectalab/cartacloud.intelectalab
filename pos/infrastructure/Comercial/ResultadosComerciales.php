<?php

namespace Pos\Infrastructure\Comercial;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Reportes\Periodo;

final class ResultadosComerciales
{
    /** @return list<array<string, mixed>> */
    public static function dePromociones(Periodo $periodo): array
    {
        $filas = UsosDePromociones::vigentes()
            ->join('promocion', fn ($union) => $union->on('promocion.tenant_id', 'usada.tenant_id')->on('promocion.id', 'usada.promocion_id'))
            ->whereBetween('venta.dia_operativo', [$periodo->desde, $periodo->hasta])
            ->when($periodo->localId !== null, fn ($ventas) => $ventas->where('venta.local_id', $periodo->localId))
            ->groupBy('promocion.id', 'promocion.nombre')->orderByRaw('sum(usada.descuento_cent) desc')->orderBy('promocion.id')
            ->selectRaw('promocion.id as promocion_id, promocion.nombre, count(*)::int as usos, sum(usada.descuento_cent)::bigint as descuento_cent, sum(venta.venta_neta_cent)::bigint as venta_neta_cent, sum(venta.costo_cent)::bigint as costo_cent, count(distinct venta.cliente_id)::int as clientes')
            ->selectRaw(<<<'SQL'
                (count(distinct venta.cliente_id) filter (where venta.cliente_id is not null and not exists (
                    select from venta anterior where anterior.tenant_id = venta.tenant_id and anterior.cliente_id = venta.cliente_id
                        and anterior.estado = 'cobrada' and anterior.abierta_en < venta.abierta_en
                )))::int as clientes_nuevos
                SQL)
            ->get();

        return array_values($filas->map(fn (object $fila): array => (array) $fila)->all());
    }

    /** @return list<array<string, mixed>> */
    public static function deSugerencias(Periodo $periodo): array
    {
        $filas = DB::table('sugerencia_mostrada as mostrada')
            ->join('venta', fn ($union) => $union->on('venta.tenant_id', 'mostrada.tenant_id')->on('venta.id', 'mostrada.venta_id')->on('venta.dia_operativo', 'mostrada.dia_operativo'))
            ->join('producto as plato', fn ($union) => $union->on('plato.tenant_id', 'mostrada.tenant_id')->on('plato.id', 'mostrada.producto_id'))
            ->join('producto as sugerido', fn ($union) => $union->on('sugerido.tenant_id', 'mostrada.tenant_id')->on('sugerido.id', 'mostrada.sugerir_producto_id'))
            ->where('mostrada.tenant_id', Tenancy::actual())->where('venta.estado', 'cobrada')
            ->whereBetween('mostrada.dia_operativo', [$periodo->desde, $periodo->hasta])
            ->when($periodo->localId !== null, fn ($ventas) => $ventas->where('mostrada.local_id', $periodo->localId))
            ->groupBy('mostrada.producto_id', 'plato.nombre', 'mostrada.sugerir_producto_id', 'sugerido.nombre', 'mostrada.fuente')
            ->orderByRaw('count(*) filter (where mostrada.aceptada) desc')->orderByRaw('count(*) desc')->orderBy('plato.nombre')
            ->selectRaw('mostrada.producto_id, plato.nombre as plato, mostrada.sugerir_producto_id, sugerido.nombre as sugerido, mostrada.fuente, count(*)::int as mostradas, (count(*) filter (where mostrada.aceptada))::int as aceptadas, sum(mostrada.importe_cent)::bigint as venta_neta_cent')
            ->get();

        return array_values($filas->map(fn (object $fila): array => [
            ...(array) $fila, 'aceptacion_bp' => intdiv((int) $fila->aceptadas * 10_000, max(1, (int) $fila->mostradas)),
        ])->all());
    }
}
