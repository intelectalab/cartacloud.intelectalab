<?php

namespace Core\Sunat\Documentos;

final readonly class Modificacion
{
    public function __construct(public string $tipo, public string $numero, public string $codigo, public string $motivo) {}
}
