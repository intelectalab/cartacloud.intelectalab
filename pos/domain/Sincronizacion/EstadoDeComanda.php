<?php

declare(strict_types=1);

namespace Pos\Domain\Sincronizacion;

enum EstadoDeComanda: string
{
    case Recibido = 'recibido';
    case EnPreparacion = 'en_preparacion';
    case Listo = 'listo';
    case Entregado = 'entregado';

    public function vaDespuesDe(self $otro): bool
    {
        $orden = self::cases();

        return array_search($this, $orden, true) > array_search($otro, $orden, true);
    }
}
