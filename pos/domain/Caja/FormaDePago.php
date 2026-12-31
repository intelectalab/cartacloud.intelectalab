<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

enum FormaDePago: string
{
    case Efectivo = 'efectivo';
    case Tarjeta = 'tarjeta';
    case Yape = 'yape';
    case Plin = 'plin';
    case Transferencia = 'transferencia';
    case TarjetaRegalo = 'tarjeta_regalo';
    case Cortesia = 'cortesia';

    /** @return list<self> */
    public static function delArqueo(): array
    {
        return array_filter(self::cases(), fn (self $forma) => $forma !== self::Cortesia);
    }
}
