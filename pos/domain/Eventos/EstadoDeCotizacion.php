<?php

declare(strict_types=1);

namespace Pos\Domain\Eventos;

enum EstadoDeCotizacion: string
{
    case Borrador = 'borrador';
    case Enviada = 'enviada';
    case Confirmada = 'confirmada';
    case Vencida = 'vencida';
    case Cerrada = 'cerrada';
    case Cancelada = 'cancelada';

    public static function actual(string $guardado, string $vigenteHasta, string $hoy): self
    {
        $estado = self::from($guardado);

        return $estado === self::Enviada && $vigenteHasta < $hoy ? self::Vencida : $estado;
    }

    /** @return list<self> */
    public function siguientes(): array
    {
        return match ($this) {
            self::Borrador => [self::Enviada, self::Cancelada],
            self::Enviada => [self::Confirmada, self::Borrador, self::Cancelada],
            self::Vencida => [self::Borrador, self::Cancelada],
            self::Confirmada => [self::Cerrada, self::Cancelada],
            self::Cerrada, self::Cancelada => [],
        };
    }
}
