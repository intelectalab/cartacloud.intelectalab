<?php

namespace Pos\Application\Costeo;

use Core\Audit\Bitacora;
use Pos\Domain\Costeo\CosteoDeReceta;
use Pos\Domain\Costeo\Ingrediente;
use Pos\Domain\Costeo\LineaDeReceta;
use Pos\Domain\Costeo\RecetaVigente;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Costeo\InsumosGuardados;
use Pos\Infrastructure\Costeo\Plato;
use Pos\Infrastructure\Costeo\RecetasGuardadas;

final readonly class AdministrarRecetas
{
    public function __construct(
        private Operacion $operacion,
        private InsumosGuardados $insumos,
        private RecetasGuardadas $recetas,
    ) {}

    /** @param  list<Ingrediente>  $ingredientes */
    public function guardarDePlato(int $productoId, array $ingredientes, ?string $procedimiento = null): int
    {
        return $this->operacion->enEmpresa(Capacidad::RecetaEditar, function (int $por) use ($productoId, $ingredientes, $procedimiento): int {
            Plato::query()->findOrFail($productoId);
            CosteoDeReceta::dePlato($this->lineas($ingredientes));
            $version = $this->recetas->guardarDePlato($productoId, $this->contenido($ingredientes), $procedimiento, $por);
            Bitacora::registrar(AccionDeCosteo::GuardarReceta, 'producto', $productoId, ['version' => $version]);

            return $version;
        });
    }

    /** @param  list<Ingrediente>  $ingredientes */
    public function guardarDePreparacion(int $insumoId, array $ingredientes, int $rendimientoMil, ?string $procedimiento = null): int
    {
        return $this->operacion->enEmpresa(Capacidad::RecetaEditar, function (int $por) use ($insumoId, $ingredientes, $rendimientoMil, $procedimiento): int {
            if (! $this->insumos->bloquear($insumoId)->es_preparacion) {
                throw ErrorDeCosteo::NoEsPreparacion->problema();
            }
            CosteoDeReceta::dePreparacion($this->lineas($ingredientes), $rendimientoMil);
            $version = $this->recetas->guardarDePreparacion($insumoId, $this->contenido($ingredientes, $rendimientoMil), $procedimiento, $por);
            Bitacora::registrar(AccionDeCosteo::GuardarReceta, 'insumo', $insumoId, ['version' => $version]);

            return $version;
        });
    }

    /** @param  list<Ingrediente>  $ingredientes */
    private function contenido(array $ingredientes, int $rendimientoMil = RecetaVigente::UNA_PORCION_MIL): RecetaVigente
    {
        return new RecetaVigente(0, $ingredientes, $rendimientoMil);
    }

    /**
     * @param  list<Ingrediente>  $ingredientes
     * @return list<LineaDeReceta>
     */
    private function lineas(array $ingredientes): array
    {
        $insumos = $this->insumos->activos(array_map(fn (Ingrediente $ingrediente): int => $ingrediente->insumoId, $ingredientes));

        return array_map(fn (Ingrediente $ingrediente): LineaDeReceta => new LineaDeReceta(
            $ingrediente->insumoId,
            $insumos[$ingrediente->insumoId]->es_preparacion,
            $ingrediente->cantidadNetaMil,
            $ingrediente->rendimientoBp,
            0,
        ), $ingredientes);
    }
}
