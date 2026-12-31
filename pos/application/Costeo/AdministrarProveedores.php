<?php

namespace Pos\Application\Costeo;

use Core\Audit\Bitacora;
use Illuminate\Support\Arr;
use Pos\Application\Permisos\Autoridad;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Costeo\Proveedor;

final readonly class AdministrarProveedores
{
    public function __construct(private Operacion $operacion) {}

    /** @param  array<string, mixed>  $datos */
    public function crear(array $datos): Proveedor
    {
        return $this->operacion->enEmpresa(Capacidad::CompraRegistrar, function () use ($datos): Proveedor {
            $proveedor = Proveedor::query()->create($datos)->refresh();
            Bitacora::registrar(AccionDeCosteo::CrearProveedor, 'proveedor', $proveedor->id, ['razon_social' => $proveedor->razon_social]);

            return $proveedor;
        });
    }

    /** @param  array<string, mixed>  $datos */
    public function editar(int $id, array $datos): Proveedor
    {
        return $this->operacion->enEmpresa(Capacidad::CompraRegistrar, function () use ($id, $datos): Proveedor {
            $proveedor = $this->bloquear($id);
            $antes = $proveedor->getAttributes();
            $proveedor->fill($datos);
            $cambios = $proveedor->getDirty();
            if ($cambios !== []) {
                $proveedor->save();
                Bitacora::registrar(AccionDeCosteo::EditarProveedor, 'proveedor', $id, [
                    'antes' => Arr::only($antes, array_keys($cambios)), 'despues' => $cambios,
                ]);
            }

            return $proveedor;
        });
    }

    public function archivar(int $id, string $motivo): void
    {
        $this->operacion->enEmpresa(Capacidad::CompraRegistrar, function () use ($id, $motivo): void {
            $proveedor = $this->bloquear($id);
            $motivo = Autoridad::motivo($motivo);
            if ($proveedor->activo) {
                $proveedor->update(['activo' => false]);
                Bitacora::registrar(AccionDeCosteo::ArchivarProveedor, 'proveedor', $id, ['motivo' => $motivo]);
            }
        });
    }

    public function reactivar(int $id): void
    {
        $this->operacion->enEmpresa(Capacidad::CompraRegistrar, function () use ($id): void {
            $proveedor = $this->bloquear($id);
            if (! $proveedor->activo) {
                $proveedor->update(['activo' => true]);
                Bitacora::registrar(AccionDeCosteo::ReactivarProveedor, 'proveedor', $id);
            }
        });
    }

    private function bloquear(int $id): Proveedor
    {
        return Proveedor::query()->lockForUpdate()->findOrFail($id);
    }
}
