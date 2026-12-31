<?php

namespace Core\Sunat\Firma;

use RuntimeException;

final class CertificadoInvalido extends RuntimeException
{
    public function __construct(public readonly MotivoDeCertificado $motivo)
    {
        parent::__construct($motivo->value);
    }
}
