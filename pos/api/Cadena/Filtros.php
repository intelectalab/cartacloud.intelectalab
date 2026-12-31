<?php

namespace Pos\Api\Cadena;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Pos\Api\Rangos;
use Pos\Infrastructure\Costeo\Calendario;

final class Filtros
{
    public static function revisar(Request $peticion): void
    {
        $peticion->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'responsable_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
        ]);
        if ($peticion->filled(['desde', 'hasta']) && $peticion->string('desde')->value() > $peticion->string('hasta')->value()) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['hasta' => 'Elige una fecha final igual o posterior a la inicial.']);
        }
    }

    /**
     * @template TFila of Model
     *
     * @param  Builder<TFila>  $consulta
     * @param  literal-string  $momento
     * @param  literal-string  $local
     */
    public static function porDiaDelLocal(Request $peticion, Builder $consulta, string $momento, string $local = 'local_id'): void
    {
        self::revisar($peticion);
        Calendario::enPeriodo($consulta, $momento, null, $peticion->string('desde')->value() ?: null, $peticion->string('hasta')->value() ?: null, $local);
    }

    /**
     * @param  Builder<covariant Model>  $consulta
     * @param  literal-string  $momento
     */
    public static function porDia(Request $peticion, Builder $consulta, string $momento): void
    {
        self::revisar($peticion);
        Rangos::deFecha($peticion, $consulta, 'desde', 'hasta', "($momento at time zone 'America/Lima')::date");
    }

    /**
     * @param  Builder<covariant Model>  $consulta
     * @param  non-empty-list<string>  $columnas
     */
    public static function porResponsable(Request $peticion, Builder $consulta, array $columnas): void
    {
        if ($peticion->filled('responsable_id')) {
            $consulta->whereAny($columnas, $peticion->integer('responsable_id'));
        }
    }

    /**
     * @param  Builder<covariant Model>  $consulta
     * @param  list<string>  $columnas
     * @param  array<string, Builder<covariant Model>>  $porNombre
     */
    public static function porTexto(Request $peticion, Builder $consulta, array $columnas, array $porNombre = []): void
    {
        $texto = trim($peticion->string('q')->value());
        if ($texto === '') {
            return;
        }
        $patron = '%'.addcslashes($texto, '\\%_').'%';
        $consulta->where(function (Builder $grupo) use ($columnas, $porNombre, $patron): void {
            foreach ($columnas as $columna) {
                $grupo->orWhere($grupo->qualifyColumn($columna), 'ilike', $patron);
            }
            foreach ($porNombre as $columna => $buscadas) {
                $grupo->orWhereIn($grupo->qualifyColumn($columna), $buscadas->clone()->select($buscadas->qualifyColumn($buscadas->getModel()->getKeyName()))->where($buscadas->qualifyColumn('nombre'), 'ilike', $patron));
            }
        });
    }
}
