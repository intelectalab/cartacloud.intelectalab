<?php

declare(strict_types=1);

namespace Pos\Domain\Cadena;

enum EstadoDePedido: string
{
    case Pedido = 'pedido';
    case Despachado = 'despachado';
    case Recibido = 'recibido';
    case ConDiferencia = 'con_diferencia';

    /** @param  list<array{despachado: int, recibido: int}>  $lineas */
    public static function alRecibir(array $lineas): self
    {
        return array_any($lineas, fn (array $linea): bool => $linea['despachado'] !== $linea['recibido']) ? self::ConDiferencia : self::Recibido;
    }
}
