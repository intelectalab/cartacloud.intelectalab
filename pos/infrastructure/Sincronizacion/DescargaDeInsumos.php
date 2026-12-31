<?php

namespace Pos\Infrastructure\Sincronizacion;

use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Costeo\Costo;
use Pos\Domain\Costeo\ModoDeDescarga;
use Pos\Domain\Costeo\RecetaVigente;
use Pos\Domain\Costeo\TipoDeMovimientoDeStock;
use Pos\Infrastructure\Costeo\CartaConCostos;
use Pos\Infrastructure\Costeo\Insumo;
use Pos\Infrastructure\Costeo\Inventario;
use Pos\Infrastructure\Costeo\Origen;
use Pos\Infrastructure\Costeo\RecetasGuardadas;

final readonly class DescargaDeInsumos
{
    public function __construct(
        private Inventario $inventario,
        private RecetasGuardadas $recetas,
        private CartaConCostos $costos,
    ) {}

    /** @param  list<int>  $productoIds */
    public function recetasDe(int $localId, array $productoIds, string $instante): RecetasDeLaVenta
    {
        return new RecetasDeLaVenta($this->recetas->dePlatosEn($productoIds, $instante), $this->costos->libroDe($localId));
    }

    /** @param  list<array{producto_id: int|null, cantidad_mil: int}>  $platos */
    public function descontar(int $localId, RecetasDeLaVenta $recetas, array $platos, TipoDeMovimientoDeStock $tipo, Origen $origen, string $fecha): void
    {
        $cantidades = [];
        foreach ($platos as $plato) {
            foreach ($recetas->platoDe($plato['producto_id'])->receta->lineas ?? [] as $linea) {
                $usada = Costo::dividir(EnteroExacto::multiplicar($linea->cantidadBrutaMil, $plato['cantidad_mil']), RecetaVigente::UNA_PORCION_MIL);
                $cantidades[$linea->insumoId] = EnteroExacto::sumar($cantidades[$linea->insumoId] ?? 0, $usada);
            }
        }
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
