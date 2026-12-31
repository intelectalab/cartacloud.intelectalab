<?php

namespace Pos\Application\Comercial;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Permisos\Local;

final class CalcularSugerencias
{
    public static function deTodosLosLocales(): int
    {
        return (int) Local::query()->orderBy('id')->pluck('id')->sum(fn (int $localId): int => self::delLocal($localId));
    }

    public static function delLocal(int $localId): int
    {
        return DB::transaction(function () use ($localId): int {
            $sugerencias = self::asociaciones($localId);
            $tabla = DB::table('sugerencia_cruzada')->where('tenant_id', Tenancy::actual())->where('local_id', $localId)->where('fuente', 'historial');
            $tabla->clone()->update(['vigente' => false]);
            foreach ($sugerencias as $sugerencia) {
                DB::table('sugerencia_cruzada')->upsert([
                    'tenant_id' => Tenancy::actual(), 'local_id' => $localId, 'producto_id' => $sugerencia->producto_id, 'sugerir_producto_id' => $sugerencia->sugerir_producto_id,
                    'fuente' => 'historial', 'puntaje_bp' => $sugerencia->puntaje_bp, 'juntos' => $sugerencia->juntos, 'vigente' => true, 'calculado_en' => DB::raw('now()'),
                ], ['tenant_id', 'local_id', 'producto_id', 'sugerir_producto_id'], ['fuente', 'puntaje_bp', 'juntos', 'vigente', 'calculado_en']);
            }

            return count($sugerencias);
        });
    }

    /** @return list<object{producto_id: int, sugerir_producto_id: int, puntaje_bp: int, juntos: int}> */
    private static function asociaciones(int $localId): array
    {
        $desde = now(Calendario::ZONA)->subDays(config()->integer('comercial.dias_de_historial'))->toDateString();

        return array_values(DB::select(<<<'SQL'
            with cuenta as (
              select distinct venta.id as venta_id, linea.producto_id, coalesce(plato.variante_de_id, plato.id) as familia_id
              from venta
              join venta_detalle linea on linea.tenant_id = venta.tenant_id and linea.venta_id = venta.id and linea.dia_operativo = venta.dia_operativo and linea.anulado_en is null
              join producto plato on plato.tenant_id = linea.tenant_id and plato.id = linea.producto_id and plato.activo
              where venta.tenant_id = ? and venta.local_id = ? and venta.estado = 'cobrada' and venta.dia_operativo >= ?
            ),
            total as (select count(distinct venta_id) as ventas from cuenta),
            base as (select producto_id, count(*) as ventas from cuenta group by producto_id),
            par as (
              select uno.producto_id, otro.producto_id as sugerir_producto_id, count(*) as juntos
              from cuenta uno join cuenta otro on otro.venta_id = uno.venta_id and otro.familia_id <> uno.familia_id
              group by uno.producto_id, otro.producto_id
            ),
            medida as (
              select par.*, (par.juntos * 10000 / suya.ventas)::int as puntaje_bp,
                row_number() over (partition by par.producto_id order by par.juntos * 10000 / suya.ventas desc, par.juntos desc, par.sugerir_producto_id) as puesto
              from par join base suya on suya.producto_id = par.producto_id join base sugerida on sugerida.producto_id = par.sugerir_producto_id cross join total
              where par.juntos >= ? and par.juntos * 10000 / suya.ventas >= ? and par.juntos * total.ventas > suya.ventas * sugerida.ventas
            )
            select producto_id, sugerir_producto_id, puntaje_bp, juntos::int as juntos from medida where puesto <= ? order by producto_id, puesto
            SQL, [
            Tenancy::actual(), $localId, $desde, config()->integer('comercial.ventas_juntos_como_minimo'),
            config()->integer('comercial.confianza_minima_bp'), config()->integer('comercial.sugerencias_por_plato'),
        ]));
    }
}
