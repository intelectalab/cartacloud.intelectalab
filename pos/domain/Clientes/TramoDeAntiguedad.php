<?php

declare(strict_types=1);

namespace Pos\Domain\Clientes;

enum TramoDeAntiguedad: string
{
    case Reciente = 'Menos de 30 días';
    case Media = 'De 30 a 90 días';
    case Antigua = 'Más de 90 días';

    public static function de(int $dias): self
    {
        return match (true) {
            $dias < 30 => self::Reciente,
            $dias <= 90 => self::Media,
            default => self::Antigua,
        };
    }
}
