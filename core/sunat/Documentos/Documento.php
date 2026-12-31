<?php

namespace Core\Sunat\Documentos;

interface Documento
{
    public function emisor(): Emisor;

    public function numero(): string;

    public function archivo(): string;
}
