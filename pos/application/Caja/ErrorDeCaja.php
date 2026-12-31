<?php

namespace Pos\Application\Caja;

use Core\Api\Problema;

enum ErrorDeCaja: string
{
    case TurnoYaCerrado = 'turno_ya_cerrado';

    public function problema(): Problema
    {
        return new Problema($this, 409, 'Turno ya cerrado', 'Este turno ya se cerró. Actualiza la pantalla para ver el resultado.');
    }
}
