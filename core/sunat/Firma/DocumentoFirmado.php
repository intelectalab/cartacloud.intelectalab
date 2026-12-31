<?php

namespace Core\Sunat\Firma;

final readonly class DocumentoFirmado
{
    public function __construct(public string $archivo, public string $xml, public string $resumen) {}
}
