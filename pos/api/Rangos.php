<?php

namespace Pos\Api;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

final class Rangos
{
    /**
     * @param  Builder<covariant Model>  $consulta
     * @param  literal-string  $columna
     */
    public static function deImporte(Request $peticion, Builder $consulta, string $columna): void
    {
        if ($peticion->filled('importe_desde')) {
            $consulta->whereRaw("$columna >= ?", [$peticion->integer('importe_desde')]);
        }
        if ($peticion->filled('importe_hasta')) {
            $consulta->whereRaw("$columna <= ?", [$peticion->integer('importe_hasta')]);
        }
    }

    /**
     * @param  Builder<covariant Model>  $consulta
     * @param  literal-string  $columna
     */
    public static function deFecha(Request $peticion, Builder $consulta, string $desde, string $hasta, string $columna): void
    {
        if ($peticion->filled($desde)) {
            $consulta->whereRaw("$columna >= ?::date", [$peticion->string($desde)->value()]);
        }
        if ($peticion->filled($hasta)) {
            $consulta->whereRaw("$columna <= ?::date", [$peticion->string($hasta)->value()]);
        }
    }

    /**
     * @param  Builder<covariant Model>  $consulta
     * @param  non-empty-list<string>  $columnas
     */
    public static function iguales(Request $peticion, Builder $consulta, array $columnas): void
    {
        foreach ($columnas as $columna) {
            if ($peticion->filled($columna)) {
                $consulta->where($consulta->qualifyColumn($columna), $peticion->string($columna)->value());
            }
        }
    }
}
