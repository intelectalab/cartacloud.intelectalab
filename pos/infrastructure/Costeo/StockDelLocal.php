<?php

namespace Pos\Infrastructure\Costeo;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Costeo\Costo;
use Pos\Domain\Costeo\ModoDeDescarga;

final class StockDelLocal
{
    private const string CANTIDAD = 'coalesce(insumo_stock.cantidad_mil, 0)';

    private const int EJEMPLOS = 3;

    private const string COSTO = 'coalesce(insumo_stock.costo_promedio_mc, 0)';

    /** @return Builder<Insumo> */
    public function insumos(int $localId): Builder
    {
        return Insumo::query()->where('insumo.activo', true)
            ->leftJoin('insumo_stock', fn ($union) => $union->on('insumo_stock.tenant_id', 'insumo.tenant_id')
                ->on('insumo_stock.insumo_id', 'insumo.id')->whereIn('insumo_stock.almacen_id', $this->almacen($localId)))
            ->select('insumo.*')->selectRaw(self::CANTIDAD.' as cantidad_mil, '.self::COSTO.' as costo_promedio_mc');
    }

    /**
     * @param  Builder<Insumo>  $insumos
     * @return Builder<Insumo>
     */
    public function porComprar(Builder $insumos): Builder
    {
        return $insumos->whereRaw(self::CANTIDAD.' < greatest(coalesce(insumo.stock_minimo_mil, 0), 0)');
    }

    /**
     * @param  Builder<Insumo>  $insumos
     * @return Builder<Insumo>
     */
    public function enEstado(Builder $insumos, EstadoDeStock $estado): Builder
    {
        return match ($estado) {
            EstadoDeStock::Negativo => $insumos->whereRaw(self::CANTIDAD.' < 0'),
            EstadoDeStock::BajoMinimo => $insumos->whereRaw(self::CANTIDAD.' >= 0 and '.self::CANTIDAD.' < coalesce(insumo.stock_minimo_mil, 0)'),
            EstadoDeStock::Normal => $insumos->whereRaw(self::CANTIDAD.' >= greatest(coalesce(insumo.stock_minimo_mil, 0), 0)'),
        };
    }

    /** @return list<array{modo: string, insumos: int, ejemplos: list<string>}> */
    private function porModo(): array
    {
        $grupos = Insumo::query()->where('activo', true)->orderBy('nombre')->orderBy('id')->get(['nombre', 'modo_descarga'])->groupBy('modo_descarga');

        return array_map(fn (ModoDeDescarga $modo): array => [
            'modo' => $modo->value,
            'insumos' => $grupos->get($modo->value)?->count() ?? 0,
            'ejemplos' => array_values($grupos->get($modo->value)?->take(self::EJEMPLOS)->pluck('nombre')->all() ?? []),
        ], ModoDeDescarga::cases());
    }

    /** @return array{insumos: int, por_comprar: int, en_negativo: int, valor_cent: int, por_modo: list<array{modo: string, insumos: int, ejemplos: list<string>}>} */
    public function resumen(int $localId): array
    {
        $insumos = $this->insumos($localId);

        return [
            'insumos' => $insumos->clone()->count(),
            'por_comprar' => $this->porComprar($insumos->clone())->count(),
            'en_negativo' => $insumos->clone()->whereRaw(self::CANTIDAD.' < 0')->count(),
            'valor_cent' => Costo::enCentimos((int) $insumos->clone()
                ->sum(DB::raw('round('.self::CANTIDAD.'::numeric * '.self::COSTO.' / 1000)'))),
            'por_modo' => $this->porModo(),
        ];
    }

    /** @return Builder<Movimiento> */
    public function kardex(int $localId, int $insumoId): Builder
    {
        return Movimiento::query()->fromSub(
            Movimiento::query()->select('movimiento_inventario.*')
                ->selectRaw('(sum(cantidad_mil) over (order by creado_en, id))::bigint as saldo_mil')
                ->whereIn('almacen_id', $this->almacen($localId))->where('insumo_id', $insumoId),
            'movimiento_inventario',
        );
    }

    /** @return Builder<Almacen> */
    private function almacen(int $localId): Builder
    {
        return Almacen::query()->select('id')->where('local_id', $localId);
    }
}
