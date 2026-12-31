<?php

namespace Pos\Infrastructure\Comercial;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class UsosDePromociones
{
    public static function tiene(int $promocionId): bool
    {
        return DB::table('venta_promocion')->where('tenant_id', Tenancy::actual())->where('promocion_id', $promocionId)->exists();
    }

    /**
     * @param  list<int>  $promocionIds
     * @return array<int, int>
     */
    public static function porPromocion(array $promocionIds): array
    {
        return array_map(intval(...), self::vigentes()->whereIn('usada.promocion_id', $promocionIds)
            ->groupBy('usada.promocion_id')->selectRaw('usada.promocion_id, count(*) as usos')->pluck('usos', 'promocion_id')->all());
    }

    public static function delCliente(int $promocionId, int $clienteId): int
    {
        return self::vigentes()->where('usada.promocion_id', $promocionId)->where('venta.cliente_id', $clienteId)->count();
    }

    public static function delCupon(int $cuponId): int
    {
        return self::vigentes()->where('usada.cupon_id', $cuponId)->count();
    }

    public static function contarEnCupones(string $ventaId): void
    {
        $cupones = DB::table('venta_promocion')->where('tenant_id', Tenancy::actual())->where('venta_id', $ventaId)->whereNotNull('cupon_id')->orderBy('cupon_id')->pluck('cupon_id');
        foreach ($cupones as $cuponId) {
            Cupon::query()->whereKey($cuponId)->lockForUpdate()->first()?->update(['usos' => self::delCupon((int) $cuponId)]);
        }
    }

    public static function vigentes(): Builder
    {
        return DB::table('venta_promocion as usada')
            ->join('venta', fn ($union) => $union->on('venta.tenant_id', 'usada.tenant_id')->on('venta.id', 'usada.venta_id')->on('venta.dia_operativo', 'usada.dia_operativo'))
            ->where('usada.tenant_id', Tenancy::actual())->where('venta.estado', '<>', 'anulada');
    }
}
