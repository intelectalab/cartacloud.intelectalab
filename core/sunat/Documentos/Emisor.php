<?php

namespace Core\Sunat\Documentos;

final readonly class Emisor
{
    public function __construct(
        public string $ruc,
        public string $razonSocial,
        public ?string $nombreComercial,
        public string $direccion,
        public ?string $ubigeo,
        public string $codigoDeEstablecimiento,
    ) {
        if (preg_match('/\A\d{11}\z/', $ruc) !== 1 || trim($razonSocial) === '' || trim($direccion) === ''
            || preg_match('/\A\d{4}\z/', $codigoDeEstablecimiento) !== 1) {
            throw new DocumentoInvalido(MotivoDeDocumento::DatosDelEmisor);
        }
    }
}
