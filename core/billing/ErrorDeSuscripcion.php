<?php

namespace Core\Billing;

use Core\Api\Problema;

enum ErrorDeSuscripcion: string
{
    case SoloLectura = 'empresa_solo_lectura';
    case SinCambios = 'suscripcion_sin_cambios';

    public function problema(): Problema
    {
        [$estado, $titulo, $detalle] = match ($this) {
            self::SoloLectura => [423, 'Tu cuenta está en solo lectura', 'Puedes consultar y exportar todo, pero no registrar ni emitir. Comunícate con CartaCloud para reactivarla.'],
            self::SinCambios => [422, 'No hay cambios', 'Elige un plan, un estado o una mensualidad diferente de la actual.'],
        };

        return new Problema($this, $estado, $titulo, $detalle);
    }
}
