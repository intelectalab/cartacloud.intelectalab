<?php

namespace Pos\Application\Costeo;

use Illuminate\Support\Str;
use Pos\Domain\Costeo\CosteoDeReceta;
use Pos\Domain\Costeo\Ingrediente;
use Pos\Domain\Costeo\LineaDeReceta;
use Pos\Domain\Costeo\TipoDeMovimientoDeStock;
use Pos\Infrastructure\Costeo\InsumosGuardados;
use Pos\Infrastructure\Costeo\Inventario;
use Pos\Infrastructure\Costeo\Origen;
use Pos\Infrastructure\Costeo\RecetasGuardadas;

final readonly class AsentarProduccion
{
    public function __construct(
        private InsumosGuardados $insumos,
        private Inventario $inventario,
        private RecetasGuardadas $recetas,
    ) {}

    public function enLocal(int $localId, int $insumoId, int $tandasMil, int $producidoMil): ProduccionAsentada
    {
        if (! $this->insumos->activos([$insumoId])[$insumoId]->es_preparacion) {
            throw ErrorDeCosteo::NoEsPreparacion->problema();
        }
        $receta = $this->recetas->dePreparaciones()[$insumoId] ?? throw ErrorDeCosteo::PreparacionSinReceta->problema();
        $almacenId = $this->inventario->almacenDe($localId);
        $existencias = $this->inventario->bloquear($almacenId, [
            $insumoId, ...array_map(fn (Ingrediente $ingrediente): int => $ingrediente->insumoId, $receta->ingredientes),
        ]);
        $producida = CosteoDeReceta::dePreparacion(array_map(fn (Ingrediente $ingrediente): LineaDeReceta => new LineaDeReceta(
            $ingrediente->insumoId,
            false,
            $ingrediente->cantidadNetaMil,
            $ingrediente->rendimientoBp,
            $existencias[$ingrediente->insumoId]->costoPromedioMc,
        )->porTandas($tandasMil), $receta->ingredientes), $producidoMil);

        $id = (string) Str::uuid();
        $origen = new Origen('produccion', $id);
        foreach ($producida->receta->lineas as $linea) {
            $this->inventario->mover(
                $localId,
                $almacenId,
                $linea->insumoId,
                TipoDeMovimientoDeStock::ProduccionSalida,
                -$linea->cantidadBrutaMil,
                $existencias[$linea->insumoId]->costoPromedioMc,
                $origen,
            );
        }
        $this->inventario->mover($localId, $almacenId, $insumoId, TipoDeMovimientoDeStock::ProduccionEntrada, $producidoMil, $producida->costoUnitMc, $origen);

        return new ProduccionAsentada($id, $receta->versionId, $receta->rendimientoMil, $producida->receta->costoCent, $producida->costoUnitMc);
    }
}
