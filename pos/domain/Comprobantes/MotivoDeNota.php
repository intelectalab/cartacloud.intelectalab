<?php

declare(strict_types=1);

namespace Pos\Domain\Comprobantes;

enum MotivoDeNota: string
{
    case Anulacion = '01';
    case ErrorEnElRuc = '02';
    case DevolucionTotal = '06';
    case DevolucionPorItem = '07';

    public function esParcial(): bool
    {
        return $this === self::DevolucionPorItem;
    }
}
