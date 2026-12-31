<?php

namespace Core\Sunat\Envio;

use DOMDocument;

final class LectorDeXml
{
    public static function leer(string $xml): ?DOMDocument
    {
        $antes = libxml_use_internal_errors(true);
        try {
            $documento = new DOMDocument;

            return $xml !== '' && $documento->loadXML($xml, LIBXML_NONET) && $documento->doctype === null ? $documento : null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($antes);
        }
    }
}
