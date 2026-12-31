<?php

namespace Core\Sunat\Envio;

use Core\Sunat\Firma\DocumentoFirmado;

interface ServicioDeSunat
{
    public function enviar(DocumentoFirmado $documento, ClaveSol $clave): string;

    public function enviarResumen(DocumentoFirmado $documento, ClaveSol $clave): string;

    public function consultarTicket(string $ticket, ClaveSol $clave): ?string;

    public function buscarConstancia(string $tipo, string $serie, int $correlativo, ClaveSol $clave): ?string;

    public function comprobarClave(ClaveSol $clave): void;
}
