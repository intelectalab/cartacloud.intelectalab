<?php

namespace Core\Billing;

enum EstadoDeSuscripcion: string
{
    case Prueba = 'prueba';
    case Activa = 'activa';
    case EnGracia = 'en_gracia';
    case SoloLectura = 'solo_lectura';
    case Suspendida = 'suspendida';
    case Baja = 'baja';

    public function permiteGuardar(): bool
    {
        return in_array($this, [self::Prueba, self::Activa, self::EnGracia], true);
    }

    public function paga(): bool
    {
        return $this === self::Activa || $this === self::EnGracia;
    }
}
