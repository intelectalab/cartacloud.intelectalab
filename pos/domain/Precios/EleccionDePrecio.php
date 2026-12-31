<?php

declare(strict_types=1);

namespace Pos\Domain\Precios;

final class EleccionDePrecio
{
    /** @param  list<PrecioDeLista>  $vigentes */
    public static function para(int $localId, string $canal, array $vigentes): ?PrecioDeLista
    {
        $elegido = null;
        foreach ($vigentes as $precio) {
            if ($precio->sirvePara($localId, $canal) && ($elegido === null || $precio->detalle() > $elegido->detalle())) {
                $elegido = $precio;
            }
        }

        return $elegido;
    }
}
