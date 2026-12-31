<?php

namespace Pos\Api\Costeo;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class Nombres
{
    /**
     * @template TFila of Model
     *
     * @param  Builder<TFila>  $filas
     * @param  Builder<covariant Model>  $buscadas
     * @return Builder<TFila>
     */
    public static function agregar(Builder $filas, string $columna, Builder $buscadas, string $nombre = 'nombre'): Builder
    {
        $tabla = $buscadas->getModel()->getTable();
        $propia = $filas->getModel()->getTable();
        if ($filas->getQuery()->columns === null) {
            $filas->select("$propia.*");
        }

        return $filas->selectSub($buscadas->select("$tabla.$nombre")->whereColumn("$tabla.id", "$propia.$columna")->limit(1), "nombre_de_$columna");
    }
}
