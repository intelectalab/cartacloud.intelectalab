<?php

declare(strict_types=1);

namespace Pos\Domain\Canales;

enum EstadoDeReserva: string
{
    case Pendiente = 'pendiente';
    case Confirmada = 'confirmada';
    case Llego = 'llego';
    case NoLlego = 'no_llego';
    case Cancelada = 'cancelada';

    /** @return list<self> */
    public function siguientes(): array
    {
        return match ($this) {
            self::Pendiente => [self::Confirmada, self::Cancelada],
            self::Confirmada => [self::Llego, self::NoLlego, self::Cancelada],
            self::Llego, self::NoLlego, self::Cancelada => [],
        };
    }

    /** @return list<string> */
    public static function queOcupan(): array
    {
        return [self::Pendiente->value, self::Confirmada->value, self::Llego->value];
    }
}
