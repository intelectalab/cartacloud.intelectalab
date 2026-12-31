<?php

namespace Pos\Application\Pronostico;

use Pos\Infrastructure\Configuracion\Empresa;

final class PlanConPronostico
{
    public static function loIncluye(): bool
    {
        return in_array(Empresa::actual()->plan, config()->array('pronostico.planes'), true);
    }
}
