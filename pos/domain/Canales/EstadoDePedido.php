<?php

declare(strict_types=1);

namespace Pos\Domain\Canales;

enum EstadoDePedido: string
{
    case PorConfirmar = 'por_confirmar';
    case Recibido = 'recibido';
    case EnCocina = 'en_cocina';
    case Listo = 'listo';
    case EnCamino = 'en_camino';
    case Entregado = 'entregado';
    case Rechazado = 'rechazado';
    case Cancelado = 'cancelado';

    /** @return list<self> */
    public function siguientes(CanalPropio $canal): array
    {
        return match ($this) {
            self::PorConfirmar => [self::Recibido, self::Rechazado],
            self::Recibido => [self::EnCocina, self::Listo, self::Cancelado],
            self::EnCocina => [self::Listo, self::Cancelado],
            self::Listo => [$canal === CanalPropio::Delivery ? self::EnCamino : self::Entregado, self::Cancelado],
            self::EnCamino => [self::Entregado, self::Cancelado],
            self::Entregado, self::Rechazado, self::Cancelado => [],
        };
    }

    public function pideMotivo(): bool
    {
        return $this === self::Rechazado || $this === self::Cancelado;
    }

    public function estaAbierto(): bool
    {
        return ! in_array($this, [self::Entregado, self::Rechazado, self::Cancelado], true);
    }

    /** @return list<string> */
    public static function abiertos(): array
    {
        return array_values(array_map(
            fn (self $estado): string => $estado->value,
            array_filter(self::cases(), fn (self $estado): bool => $estado->estaAbierto()),
        ));
    }
}
