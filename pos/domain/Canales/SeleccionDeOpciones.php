<?php

declare(strict_types=1);

namespace Pos\Domain\Canales;

final class SeleccionDeOpciones
{
    /**
     * @param  list<array{minimo: int, maximo: int, opciones: list<int>}>  $grupos
     * @param  list<int>  $elegidas
     */
    public static function esValida(array $grupos, array $elegidas): bool
    {
        if (count($elegidas) !== count(array_unique($elegidas))) {
            return false;
        }
        $validas = 0;
        foreach ($grupos as $grupo) {
            $delGrupo = count(array_intersect($elegidas, $grupo['opciones']));
            if ($delGrupo < $grupo['minimo'] || $delGrupo > $grupo['maximo']) {
                return false;
            }
            $validas += $delGrupo;
        }

        return $validas === count($elegidas);
    }
}
