<?php

declare(strict_types=1);

namespace Pos\Domain\Comprobantes;

enum EstadoDelComprobante: string
{
    case Emitido = 'emitido';
    case Enviado = 'enviado';
    case Aceptado = 'aceptado';
    case Observado = 'observado';
    case Rechazado = 'rechazado';
    case Baja = 'baja';

    public function vale(): bool
    {
        return ! in_array($this, [self::Rechazado, self::Baja], true);
    }

    public function loTieneSunat(): bool
    {
        return in_array($this, [self::Aceptado, self::Observado], true);
    }

    /** @return list<string> */
    public static function vigentes(): array
    {
        return array_values(array_map(
            fn (self $estado): string => $estado->value,
            array_filter(self::cases(), fn (self $estado): bool => $estado->vale()),
        ));
    }
}
