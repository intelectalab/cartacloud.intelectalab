<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Costeo\Existencia;
use Pos\Domain\Costeo\TipoDeMovimientoDeStock;
use Pos\Infrastructure\Permisos\Local;

final class Inventario
{
    public function almacenDe(int $localId): int
    {
        Local::query()->findOrFail($localId);
        Almacen::query()->insertOrIgnore(['tenant_id' => Tenancy::actual(), 'local_id' => $localId]);

        return Almacen::query()->where('local_id', $localId)->valueOrFail('id');
    }

    /**
     * @param  list<int>  $insumoIds
     * @return array<int, Existencia>
     */
    public function bloquear(int $almacenId, array $insumoIds): array
    {
        $ids = array_values(array_unique($insumoIds));
        sort($ids);
        Saldo::query()->insertOrIgnore(array_map(
            fn (int $id): array => ['tenant_id' => Tenancy::actual(), 'almacen_id' => $almacenId, 'insumo_id' => $id],
            $ids,
        ));
        $existencias = [];
        foreach (Saldo::query()->where('almacen_id', $almacenId)->whereIn('insumo_id', $ids)->orderBy('insumo_id')->lockForUpdate()->get() as $saldo) {
            $existencias[$saldo->insumo_id] = new Existencia($saldo->cantidad_mil, $saldo->costo_promedio_mc);
        }

        return $existencias;
    }

    public function mover(
        int $localId,
        int $almacenId,
        int $insumoId,
        TipoDeMovimientoDeStock $tipo,
        int $cantidadMil,
        int $costoUnitMc,
        Origen $origen,
        ?string $fecha = null,
    ): void {
        $nueva = $this->bloquear($almacenId, [$insumoId])[$insumoId]->mover($tipo, $cantidadMil, $costoUnitMc);
        Movimiento::query()->insert([
            'tenant_id' => Tenancy::actual(), 'fecha' => $fecha ?? Calendario::diaOperativo($localId), 'almacen_id' => $almacenId,
            'insumo_id' => $insumoId, 'tipo' => $tipo->value, 'cantidad_mil' => $cantidadMil, 'costo_unit_mc' => $costoUnitMc,
            'origen_tipo' => $origen->tipo, 'origen_id' => (string) $origen->id, 'creado_en' => DB::raw('clock_timestamp()'),
        ]);
        Saldo::query()->where('almacen_id', $almacenId)->where('insumo_id', $insumoId)->update([
            'cantidad_mil' => $nueva->cantidadMil, 'costo_promedio_mc' => $nueva->costoPromedioMc, 'actualizado_en' => DB::raw('now()'),
        ]);
    }
}
