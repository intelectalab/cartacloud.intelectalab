<?php

namespace Pos\Infrastructure\Costeo;

final class ComprasGuardadas
{
    public function costoAnteriorCent(int $almacenId, int $insumoId, int $recepcionActualId): ?int
    {
        return LineaDeRecepcion::query()->where('insumo_id', $insumoId)->where('recepcion_id', '<', $recepcionActualId)
            ->whereIn('recepcion_id', Recepcion::query()->select('id')->where('almacen_id', $almacenId))
            ->orderByDesc('id')->value('costo_unit_compra_cent');
    }
}
