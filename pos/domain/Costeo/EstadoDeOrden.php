<?php

declare(strict_types=1);

namespace Pos\Domain\Costeo;

enum EstadoDeOrden: string
{
    case Emitida = 'emitida';
    case Parcial = 'parcial';
    case Recibida = 'recibida';
    case Cancelada = 'cancelada';

    /**
     * @param  array<int, int>  $pedido
     * @param  array<int, int>  $recibido
     */
    public static function segun(array $pedido, array $recibido): self
    {
        return match (true) {
            array_sum($recibido) === 0 => self::Emitida,
            array_all($pedido, fn (int $cantidad, int $insumoId): bool => ($recibido[$insumoId] ?? 0) >= $cantidad) => self::Recibida,
            default => self::Parcial,
        };
    }

    public function recibe(): bool
    {
        return $this === self::Emitida || $this === self::Parcial;
    }
}
