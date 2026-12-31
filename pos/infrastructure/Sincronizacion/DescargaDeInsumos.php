<?php

namespace Pos\Infrastructure\Sincronizacion;

use Pos\Domain\Costeo\ModoDeDescarga;
use Pos\Domain\Costeo\TipoDeMovimientoDeStock;
use Pos\Infrastructure\Costeo\Insumo;
use Pos\Infrastructure\Costeo\Inventario;
use Pos\Infrastructure\Costeo\Origen;

final readonly class DescargaDeInsumos
{
    public function __construct(private Inventario $inventario) {}

    /** @param  array<int, int>  $cantidades */
    public function descontar(int $localId, array $cantidades, TipoDeMovimientoDeStock $tipo, Origen $origen, string $fecha): void
    {
        $descuentan = Insumo::query()->whereIn('id', array_keys($cantidades))->where('modo_descarga', ModoDeDescarga::PorReceta->value)->orderBy('id')->pluck('id')->all();
        $cantidades = array_filter(array_intersect_key($cantidades, array_flip($descuentan)));
        if ($cantidades === []) {
            return;
        }
        ksort($cantidades);
        $almacenId = $this->inventario->almacenDe($localId);
        $existencias = $this->inventario->bloquear($almacenId, array_keys($cantidades));
        foreach ($cantidades as $insumoId => $cantidad) {
            $antes = $existencias[$insumoId];
            $this->inventario->mover($localId, $almacenId, $insumoId, $tipo, -$cantidad, $antes->costoPromedioMc, $origen, $fecha);
            if ($antes->cantidadMil >= 0 && $antes->cantidadMil < $cantidad) {
                BandejaDeRevision::anotar(TipoDeRevision::StockNegativo, $localId, 'insumo', (string) $insumoId, [
                    'origen_tipo' => $origen->tipo, 'origen_id' => (string) $origen->id, 'cantidad_mil' => $antes->cantidadMil - $cantidad,
                ]);
            }
        }
    }
}
