<?php

namespace Pos\Application\Autorizaciones;

use Core\Api\Problema;

enum ErrorDeAutorizacion: string
{
    case PinIncorrecto = 'pin_incorrecto';
    case AutorizacionPropia = 'autorizacion_propia';

    public function problema(): Problema
    {
        [$estado, $titulo, $detalle] = match ($this) {
            self::PinIncorrecto => [422, 'No se pudo autorizar', 'El usuario o el PIN no coinciden. Revísalos y vuelve a intentarlo.'],
            self::AutorizacionPropia => [409, 'Debe autorizar otra persona', 'No puedes autorizar tu propio pedido. Pide a otra persona con ese permiso que lo apruebe.'],
        };

        return new Problema($this, $estado, $titulo, $detalle);
    }
}
