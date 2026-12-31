<?php

namespace Pos\Infrastructure\Costeo;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Illuminate\Database\Eloquent\Builder;

final class InsumosGuardados
{
    /**
     * @param  list<int>  $ids
     * @return array<int, Insumo>
     */
    public function activos(array $ids): array
    {
        $insumos = Insumo::query()->where('activo', true)->whereIn('id', $ids)->sharedLock()->get()->keyBy('id')->all();
        if (array_diff($ids, array_keys($insumos)) !== []) {
            throw Problema::de(CodigoDeError::RelacionInvalida);
        }

        return $insumos;
    }

    /**
     * @param  Builder<Insumo>  $insumos
     * @return Builder<Insumo>
     */
    public static function delProveedor(Builder $insumos, int $proveedorId): Builder
    {
        return $insumos->whereIn('insumo.id', LineaDeRecepcion::query()->select('insumo_id')
            ->whereIn('recepcion_id', Recepcion::query()->select('id')->where('proveedor_id', $proveedorId)));
    }

    public function bloquear(int $id): Insumo
    {
        return Insumo::query()->lockForUpdate()->findOrFail($id);
    }

    public function tieneUnidadEnUso(int $id): bool
    {
        return Movimiento::query()->where('insumo_id', $id)->exists()
            || LineaDeVersion::query()->where('insumo_id', $id)->exists()
            || Receta::query()->where('insumo_id', $id)->exists();
    }
}
