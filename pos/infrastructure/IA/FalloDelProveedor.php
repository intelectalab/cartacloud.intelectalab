<?php

namespace Pos\Infrastructure\IA;

use RuntimeException;

final class FalloDelProveedor extends RuntimeException
{
    public function __construct(public readonly MotivoDeFallo $motivo, public readonly ?int $esperaMs = null)
    {
        parent::__construct("El proveedor de IA falló: $motivo->value.");
    }
}
