<?php

namespace Pos\Infrastructure\Eventos;

use Illuminate\Database\Eloquent\Builder;
use Pos\Domain\Calculo\Redondeo;
use Pos\Domain\Costeo\Costo;
use Pos\Domain\Costeo\Margen;
use Pos\Domain\Eventos\EstadoDeCotizacion;
use Pos\Infrastructure\Costeo\Calendario;

final class ResumenDeEventos
{
    private const int ENTERO_BP = 10000;

    /** @return array{cartera_cent: int, confirmado_cent: int, tasa_cierre_bp: int|null, margen_real_bp: int|null, por_tipo: list<array<string, mixed>>} */
    public static function de(?int $localId, ?string $desde, ?string $hasta): array
    {
        $dia = "(fecha_evento at time zone '".Calendario::ZONA."')::date";
        $base = fn (): Builder => Cotizacion::query()
            ->when($localId !== null, fn (Builder $filas) => $filas->where('local_id', $localId))
            ->when($desde !== null, fn (Builder $filas) => $filas->whereRaw("$dia >= ?", [$desde]))
            ->when($hasta !== null, fn (Builder $filas) => $filas->whereRaw("$dia <= ?", [$hasta]));
        $ganadas = $base()->whereNotNull('confirmada_en')->count();
        $perdidas = Cotizacion::enEstado($base(), EstadoDeCotizacion::Vencida)->count()
            + $base()->where('estado', 'cancelada')->whereNotNull('enviada_en')->whereNull('confirmada_en')->count();
        $cerradas = $base()->toBase()->where('estado', 'cerrada')->whereNotNull('costo_real_cent')->whereNotNull('valor_venta_cent')
            ->selectRaw('coalesce(sum(valor_venta_cent), 0)::bigint as venta, coalesce(sum(costo_real_cent), 0)::bigint as costo')->first();
        $resueltas = $ganadas + $perdidas;

        return [
            'cartera_cent' => (int) Cotizacion::enEstado($base(), EstadoDeCotizacion::Enviada)->sum('total_cent'),
            'confirmado_cent' => (int) Cotizacion::enEstado($base(), EstadoDeCotizacion::Confirmada)->sum('total_cent'),
            'tasa_cierre_bp' => $resueltas === 0 ? null : Redondeo::dividir($ganadas * self::ENTERO_BP, $resueltas),
            'margen_real_bp' => Margen::calcular((int) ($cerradas->venta ?? 0), (int) ($cerradas->costo ?? 0) * Costo::MILESIMOS_POR_CENTIMO)->margenBp,
            'por_tipo' => array_values($base()->toBase()->whereIn('estado', ['confirmada', 'cerrada'])
                ->selectRaw('min(tipo_evento) as tipo, count(*) as eventos, sum(personas)::bigint as personas, sum(total_cent)::bigint as total_cent')
                ->groupByRaw('lower(trim(tipo_evento))')->orderByDesc('total_cent')->get()
                ->map(fn (object $fila): array => ['tipo' => $fila->tipo, 'eventos' => (int) $fila->eventos, 'personas' => (int) $fila->personas, 'total_cent' => (int) $fila->total_cent])->all()),
        ];
    }
}
