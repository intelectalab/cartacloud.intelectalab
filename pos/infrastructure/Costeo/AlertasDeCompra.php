<?php

namespace Pos\Infrastructure\Costeo;

use Pos\Domain\Costeo\AlertaDePrecio;
use Pos\Domain\Costeo\PlatoAfectado;
use Pos\Domain\Costeo\UnidadDeCompra;

final readonly class AlertasDeCompra
{
    public function __construct(
        private AlertaDeLaEmpresa $alerta,
        private ComprasGuardadas $compras,
        private CartaConCostos $carta,
        private ListasDelLocal $listas,
        private TasaDelIgv $tasas,
    ) {}

    /** @return list<array<string, mixed>> */
    public function de(Recepcion $recepcion, bool $conMargenes): array
    {
        $umbralBp = $this->alerta->umbralBp();
        $lineas = LineaDeRecepcion::query()->where('recepcion_id', $recepcion->id)->where('variacion_precio_bp', '>=', $umbralBp)->orderBy('id')->get();
        $insumos = Insumo::query()->findMany($lineas->pluck('insumo_id'))->keyBy('id');
        $alertas = [];
        foreach ($lineas as $linea) {
            $anterior = $this->compras->costoAnteriorCent($recepcion->almacen_id, $linea->insumo_id, $recepcion->id);
            $insumo = $insumos->get($linea->insumo_id);
            if ($insumo === null || ! AlertaDePrecio::comparar($anterior, $linea->costo_unit_compra_cent, $umbralBp)->superaUmbral) {
                continue;
            }
            $unidad = new UnidadDeCompra($insumo->factor_conversion);
            $alertas[] = [
                'insumo_id' => $insumo->id,
                'nombre' => $insumo->nombre,
                'unidad_compra' => $insumo->unidad_compra,
                'variacion_bp' => $linea->variacion_precio_bp,
                'costo_anterior_cent' => $anterior,
                'costo_nuevo_cent' => $linea->costo_unit_compra_cent,
                'platos' => $this->platos(
                    $recepcion->localId(),
                    $insumo->id,
                    $unidad->costoDeConsumoMc((int) $anterior),
                    $unidad->costoDeConsumoMc($linea->costo_unit_compra_cent),
                    $conMargenes,
                ),
            ];
        }

        return $alertas;
    }

    /** @return list<array<string, mixed>> */
    private function platos(int $localId, int $insumoId, int $anteriorMc, int $nuevoMc, bool $conMargenes): array
    {
        $fecha = Calendario::hoy();
        if ($this->tasas->vigente($fecha) === null) {
            return [];
        }
        $afectados = [];
        foreach ($this->listas->para($localId) as $lista) {
            foreach ($this->carta->platosCuyoMargenCae($localId, $lista->id, $fecha, $insumoId, $anteriorMc, $nuevoMc) as $plato) {
                $afectados[$plato->productoId] ??= $plato;
            }
        }
        $nombres = Plato::query()->whereIn('id', array_keys($afectados))->pluck('nombre', 'id');

        return array_values(array_map(fn (PlatoAfectado $plato): array => [
            'producto_id' => $plato->productoId,
            'nombre' => $nombres[$plato->productoId] ?? null,
            'margen_antes_bp' => $conMargenes && $plato->costoCompleto ? $plato->antes->margenBp : null,
            'margen_despues_bp' => $conMargenes && $plato->costoCompleto ? $plato->despues->margenBp : null,
        ], $afectados));
    }
}
