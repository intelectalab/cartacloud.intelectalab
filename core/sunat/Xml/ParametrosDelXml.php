<?php

namespace Core\Sunat\Xml;

final readonly class ParametrosDelXml
{
    public function __construct(
        public string $codigoDelRecargo = '46',
        public string $documentoSinCliente = '-',
        public string $nombreSinCliente = 'CLIENTES VARIOS',
    ) {}
}
