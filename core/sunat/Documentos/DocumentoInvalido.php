<?php

namespace Core\Sunat\Documentos;

use RuntimeException;

final class DocumentoInvalido extends RuntimeException
{
    public function __construct(public readonly MotivoDeDocumento $motivo, public readonly string $tecnico = '')
    {
        parent::__construct(trim($motivo->value.' '.$tecnico));
    }
}
