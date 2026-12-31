<?php

namespace Core\Auth\Interno;

use Closure;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;

final class EmpresasDelEquipo
{
    /**
     * @template T
     *
     * @param  Closure(int): T  $accion
     * @return list<T>
     */
    public static function enCada(Closure $accion): array
    {
        return array_map(fn (int $id): mixed => Tenancy::ejecutarComo($id, fn (): mixed => $accion($id)), self::identificadores());
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $accion
     * @return T
     */
    public static function en(int $empresaId, Closure $accion): mixed
    {
        abort_unless(in_array($empresaId, self::identificadores(), true), 404);

        return Tenancy::ejecutarComo($empresaId, $accion);
    }

    /** @return list<int> */
    private static function identificadores(): array
    {
        EquipoInterno::exigir();

        return array_values(DB::query()->fromRaw('tenants_existentes() as t(id)')->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
    }
}
