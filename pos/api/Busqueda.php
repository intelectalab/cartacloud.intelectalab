<?php

namespace Pos\Api;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

final class Busqueda
{
    /**
     * @param  Builder<covariant Model>  $consulta
     * @param  non-empty-list<string>  $columnas
     */
    public static function aplicar(Request $peticion, Builder $consulta, array $columnas): void
    {
        $texto = trim($peticion->string('q')->value());
        if ($texto !== '') {
            $consulta->where(fn (Builder $grupo) => $grupo->whereAny($columnas, 'ilike', '%'.addcslashes($texto, '\\%_').'%'));
        }
    }
}
