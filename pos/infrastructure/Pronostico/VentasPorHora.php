<?php

namespace Pos\Infrastructure\Pronostico;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Pronostico\HistoriaDelLocal;
use Pos\Domain\Pronostico\VentaDeHora;
use Pos\Infrastructure\Reportes\HechosDeVenta;
use Pos\Infrastructure\Reportes\Periodo;
use Pos\Infrastructure\Reportes\VentasDelPeriodo;
use Pos\Infrastructure\Suscripcion\Feriado;
use stdClass;

final class VentasPorHora
{
    private const string POR_HORA = <<<'SQL'
        , fila as (
            select h.signo, h.dia, extract(hour from h.momento at time zone h.zona)::int as hora, linea.consumo_cent, linea.igv_cent,
                h.recargo_cent, h.propina_cent, h.icbper_cent, h.envio_cent, 1 as cuentas
            from hecho h
            cross join lateral (
                select coalesce(sum(d.total_cent), 0) as consumo_cent, coalesce(sum(d.igv_cent), 0) as igv_cent
                from venta_detalle d
                where d.tenant_id = (select empresa from pedido) and d.venta_id = h.id and d.dia_operativo = h.dia_operativo and d.anulado_en is null
            ) linea
            union all
            select signo, dia, extract(hour from momento at time zone zona)::int, consumo_cent, igv_cent, recargo_cent, 0, 0, 0, 0 from nota
        )
        select signo, dia::text as dia, hora, sum(consumo_cent)::bigint as consumo_cent, sum(igv_cent)::bigint as igv_cent,
            sum(recargo_cent)::bigint as recargo_cent, sum(propina_cent)::bigint as propina_cent, sum(icbper_cent)::bigint as icbper_cent,
            sum(envio_cent)::bigint as envio_cent, sum(cuentas)::bigint as cuentas, 0 as unidades_mil, 0 as costo_mc, 0 as sin_costo_cent
        from fila group by signo, dia, hora
        order by dia, hora
        SQL;

    private const string ANULADOS = <<<'SQL'
        select v.dia_operativo::text as dia, count(*) as total
        from venta v
        join venta_detalle d on d.tenant_id = v.tenant_id and d.venta_id = v.id and d.dia_operativo = v.dia_operativo
        where v.tenant_id = ? and v.local_id = ? and v.dia_operativo between ? and ? and d.anulado_en is not null
        group by v.dia_operativo
        SQL;

    public static function historia(int $localId, string $hoy): HistoriaDelLocal
    {
        $desde = CarbonImmutable::parse($hoy)->subDays(config()->integer('pronostico.dias_de_historia'))->toDateString();
        $hasta = CarbonImmutable::parse($hoy)->addDays(config()->integer('pronostico.dias_por_delante'))->toDateString();
        $ayer = CarbonImmutable::parse($hoy)->subDay()->toDateString();
        $ventas = collect(HechosDeVenta::consultar(self::POR_HORA, new Periodo($localId, $desde, $ayer)))
            ->groupBy(fn (stdClass $fila): string => "$fila->dia|$fila->hora")
            ->map(function (Collection $filas): VentaDeHora {
                $primera = $filas->firstOrFail();
                $totales = VentasDelPeriodo::totales($filas);

                return new VentaDeHora($primera->dia, $primera->hora, $totales->ventaNetaCent, $totales->cuentas);
            });

        return new HistoriaDelLocal(array_values($ventas->all()), array_keys(Feriado::entre($desde, $hasta)), self::primerDia($localId), $desde, $hoy);
    }

    /** @return array<string, int> */
    public static function anulados(int $localId, string $desde, string $hasta): array
    {
        return array_column(DB::select(self::ANULADOS, [Tenancy::actual(), $localId, $desde, $hasta]), 'total', 'dia');
    }

    private static function primerDia(int $localId): ?string
    {
        $dia = DB::table('venta')->where('tenant_id', Tenancy::actual())->where('local_id', $localId)->where('estado', 'cobrada')->min('dia_operativo');

        return is_string($dia) ? $dia : null;
    }
}
