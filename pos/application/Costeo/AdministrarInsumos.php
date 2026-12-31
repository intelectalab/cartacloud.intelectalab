<?php

namespace Pos\Application\Costeo;

use Core\Audit\Bitacora;
use Illuminate\Support\Arr;
use Pos\Application\Permisos\Autoridad;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Costeo\AlergenosGuardados;
use Pos\Infrastructure\Costeo\Insumo;
use Pos\Infrastructure\Costeo\InsumosGuardados;
use Pos\Infrastructure\Costeo\RecetasGuardadas;

final readonly class AdministrarInsumos
{
    private const array UNIDADES = ['unidad_compra', 'unidad_consumo', 'factor_conversion', 'es_preparacion'];

    public function __construct(
        private Operacion $operacion,
        private InsumosGuardados $insumos,
        private RecetasGuardadas $recetas,
        private AlergenosGuardados $alergenos,
    ) {}

    /** @param  list<int>  $alergenos */
    public function crear(DatosDeInsumo $datos, array $alergenos = []): Insumo
    {
        return $this->operacion->enEmpresa(Capacidad::RecetaEditar, function () use ($datos, $alergenos): Insumo {
            $insumo = Insumo::query()->create($datos->columnas());
            $this->alergenos->elegir($insumo->id, $alergenos);
            Bitacora::registrar(AccionDeCosteo::CrearInsumo, 'insumo', $insumo->id, ['nombre' => $insumo->nombre]);

            return $insumo;
        });
    }

    /** @param  list<int>|null  $alergenos */
    public function editar(int $id, DatosDeInsumo $datos, ?array $alergenos = null): void
    {
        $this->operacion->enEmpresa(Capacidad::RecetaEditar, function () use ($id, $datos, $alergenos): void {
            $insumo = $this->insumos->bloquear($id);
            $antes = $insumo->getAttributes();
            $insumo->fill($datos->columnas());
            if ($insumo->isDirty(self::UNIDADES) && $this->insumos->tieneUnidadEnUso($id)) {
                throw ErrorDeCosteo::UnidadEnUso->problema();
            }
            $cambios = $insumo->getDirty();
            $insumo->save();
            $antes = Arr::only($antes, array_keys($cambios));
            $elegidos = $this->alergenos->deInsumo($id);
            if ($alergenos !== null && $this->alergenos->elegir($id, $alergenos)) {
                $antes['alergenos'] = $elegidos;
                $cambios['alergenos'] = $this->alergenos->deInsumo($id);
            }
            if ($cambios !== []) {
                Bitacora::registrar(AccionDeCosteo::EditarInsumo, 'insumo', $id, ['antes' => $antes, 'despues' => $cambios]);
            }
        });
    }

    public function archivar(int $id, string $motivo): void
    {
        $this->operacion->enEmpresa(Capacidad::RecetaEditar, function () use ($id, $motivo): void {
            $insumo = $this->insumos->bloquear($id);
            $motivo = Autoridad::motivo($motivo);
            if ($this->recetas->usanElInsumo($id)) {
                throw ErrorDeCosteo::InsumoEnUso->problema();
            }
            $insumo->update(['activo' => false]);
            Bitacora::registrar(AccionDeCosteo::ArchivarInsumo, 'insumo', $id, ['motivo' => $motivo]);
        });
    }

    public function reactivar(int $id): void
    {
        $this->operacion->enEmpresa(Capacidad::RecetaEditar, function () use ($id): void {
            $insumo = $this->insumos->bloquear($id);
            if (! $insumo->activo) {
                $insumo->update(['activo' => true]);
                Bitacora::registrar(AccionDeCosteo::ReactivarInsumo, 'insumo', $id);
            }
        });
    }
}
