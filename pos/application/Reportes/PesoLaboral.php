<?php

namespace Pos\Application\Reportes;

use Pos\Application\Personal\InformeLaboral;
use Pos\Domain\Reportes\Proporcion;
use Pos\Infrastructure\Reportes\Periodo;

final class PesoLaboral
{
    public static function enPuntosBasicos(Periodo $periodo, int $ventaNetaCent): ?int
    {
        if ($ventaNetaCent <= 0) {
            return null;
        }
        $informe = InformeLaboral::calcular($periodo->localId, $periodo->desde, $periodo->hasta);
        $completo = $informe['real']['segundos'] > 0 && ! in_array(true, array_column($informe['personas'], 'sin_costo'), true);

        return $completo ? Proporcion::enPuntosBasicos($informe['real']['costo_cent'], $ventaNetaCent) : null;
    }
}
