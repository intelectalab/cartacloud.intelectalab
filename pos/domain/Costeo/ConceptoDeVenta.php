<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

enum ConceptoDeVenta: string
{
    case Consumo = 'consumo';
    case Recargo = 'recargo';
    case Propina = 'propina';
    case Icbper = 'icbper';
    case TarjetaDeRegalo = 'tarjeta_regalo';
    case Envio = 'envio';

    public function esVentaNeta(): bool
    {
        return match ($this) {
            self::Consumo => true,
            self::Recargo, self::Propina, self::Icbper, self::TarjetaDeRegalo, self::Envio => false,
        };
    }
}
