<?php

namespace Pos\Application\Costeo;

use Core\Audit\Bitacora;
use Illuminate\Support\Str;
use Pos\Domain\Costeo\CosteoDeReceta;
use Pos\Domain\Costeo\Ingrediente;
use Pos\Domain\Costeo\LineaDeReceta;
use Pos\Domain\Costeo\TipoDeMovimientoDeStock;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Costeo\InsumosGuardados;
use Pos\Infrastructure\Costeo\Inventario;
use Pos\Infrastructure\Costeo\Origen;
use Pos\Infrastructure\Costeo\RecetasGuardadas;

final readonly class RegistrarProduccion
{
    public function __construct(
        private Operacion $operacion,
        private InsumosGuardados $insumos,
        private Inventario $inventario,
        private RecetasGuardadas $recetas,
    ) {}

    public function producir(int $localId, int $insumoId, int $tandasMil, int $producidoMil): string
    {
        return $this->operacion->enLocal(Capacidad::InventarioMover, $localId, function () use ($localId, $insumoId, $tandasMil, $producidoMil): string {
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

            $origen = new Origen('produccion', (string) Str::uuid());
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
            Bitacora::registrar(AccionDeCosteo::RegistrarProduccion, 'produccion', $origen->id, [
                'insumo_id' => $insumoId, 'version' => $receta->versionId, 'tandas_mil' => $tandasMil, 'producido_mil' => $producidoMil,
            ], $localId);

            return (string) $origen->id;
        });
    }
}
