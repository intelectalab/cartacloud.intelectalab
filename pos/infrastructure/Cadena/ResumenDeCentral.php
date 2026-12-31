<?php

namespace Pos\Infrastructure\Cadena;

use Illuminate\Database\Eloquent\Builder;
use Pos\Domain\Cadena\EstadoDePedido;
use Pos\Domain\Cadena\RendimientoDeLote;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Costeo\Insumo;
use Pos\Infrastructure\Permisos\Local;

final class ResumenDeCentral
{
    /** @return array{lotes: int, costo_total_cent: int|null, pedidos: int, pedidos_con_diferencia: int, por_atender: int, productos: list<array<string, mixed>>} */
    public static function de(string $desde, string $hasta, bool $conCostos): array
    {
        $centrales = Local::query()->where('tipo', 'cocina_central')->pluck('id')->all();
        $lotes = self::enElPeriodo(Lote::query(), 'local_id', 'producido_en', $centrales, $desde, $hasta)->toBase()
            ->groupBy('insumo_id')->selectRaw('insumo_id, count(*) as lotes, sum(teorico_mil)::bigint as teorico, sum(producido_mil)::bigint as producido, sum(costo_total_cent)::bigint as costo')->get();
        $insumos = Insumo::query()->findMany($lotes->pluck('insumo_id'))->keyBy('id');
        $pedidos = self::enElPeriodo(PedidoCentral::query(), 'central_id', 'pedido_en', $centrales, $desde, $hasta)->whereNull('anulado_en')->toBase()
            ->groupBy('estado')->selectRaw('estado, count(*) as cuantos')->pluck('cuantos', 'estado');

        return [
            'lotes' => (int) $lotes->sum('lotes'),
            'costo_total_cent' => $conCostos ? (int) $lotes->sum('costo') : null,
            'pedidos' => (int) $pedidos->sum(),
            'pedidos_con_diferencia' => (int) $pedidos->get(EstadoDePedido::ConDiferencia->value, 0),
            'por_atender' => PedidoCentral::query()->where('estado', EstadoDePedido::Pedido->value)->whereNull('anulado_en')->count(),
            'productos' => array_values($lotes->map(function (object $fila) use ($insumos, $conCostos): array {
                $rendimiento = RendimientoDeLote::guardado((int) $fila->teorico, (int) $fila->producido);

                return [
                    'insumo_id' => $fila->insumo_id,
                    'insumo' => $insumos->get($fila->insumo_id)?->nombre,
                    'unidad_consumo' => $insumos->get($fila->insumo_id)?->unidad_consumo,
                    'lotes' => $fila->lotes,
                    'teorico_mil' => $rendimiento->teoricoMil,
                    'producido_mil' => $rendimiento->producidoMil,
                    'merma_mil' => $rendimiento->mermaMil,
                    'merma_bp' => $rendimiento->mermaBp,
                    'costo_total_cent' => $conCostos ? (int) $fila->costo : null,
                ];
            })->sortBy('insumo')->all()),
        ];
    }

    /**
     * @template TFila of Lote|PedidoCentral
     *
     * @param  Builder<TFila>  $consulta
     * @param  literal-string  $columna
     * @param  array<int, int>  $centrales
     * @return Builder<TFila>
     */
    private static function enElPeriodo(Builder $consulta, string $columnaDeLocal, string $columna, array $centrales, string $desde, string $hasta): Builder
    {
        return $consulta->where(function (Builder $deAlguna) use ($columnaDeLocal, $columna, $centrales, $desde, $hasta): void {
            $deAlguna->whereRaw('false');
            foreach ($centrales as $centralId) {
                $deAlguna->orWhere(function (Builder $deEsta) use ($columnaDeLocal, $columna, $centralId, $desde, $hasta): void {
                    $deEsta->where($columnaDeLocal, $centralId);
                    Calendario::enPeriodo($deEsta, $columna, $centralId, $desde, $hasta);
                });
            }
        });
    }
}
