<?php

namespace Pos\Infrastructure\Costeo;

enum EstadoDeStock: string
{
    case Normal = 'normal';
    case BajoMinimo = 'bajo_minimo';
    case Negativo = 'negativo';

    public static function segun(int $cantidadMil, ?int $minimoMil): self
    {
        return match (true) {
            $cantidadMil < 0 => self::Negativo,
            $minimoMil !== null && $cantidadMil < $minimoMil => self::BajoMinimo,
            default => self::Normal,
        };
    }
}
