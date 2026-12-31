<?php

namespace Core\Sunat\Envio;

use RuntimeException;

final class FalloDeEnvio extends RuntimeException
{
    public function __construct(public readonly MotivoDeFallo $motivo, public readonly ?string $codigo = null, public readonly string $mensaje = '')
    {
        parent::__construct(trim("$motivo->value $codigo"));
    }
}
