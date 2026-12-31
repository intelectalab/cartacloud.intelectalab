<?php

namespace Core\Sunat\Documentos;

final readonly class Receptor
{
    public function __construct(public string $tipoDeDocumento, public string $numero, public string $nombre, public ?string $direccion = null) {}
}
