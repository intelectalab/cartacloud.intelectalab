<?php

namespace Core\Sunat\Xml;

use Core\Sunat\Documentos\DocumentoInvalido;
use Core\Sunat\Documentos\MotivoDeDocumento;
use DOMDocument;
use LibXMLError;

final class Esquemas
{
    private const array ARCHIVOS = [
        'Invoice' => 'ubl21/maindoc/UBL-Invoice-2.1.xsd',
        'CreditNote' => 'ubl21/maindoc/UBL-CreditNote-2.1.xsd',
        'SummaryDocuments' => 'sunat20/maindoc/UBL-SummaryDocuments-2.0.xsd',
        'VoidedDocuments' => 'sunat20/maindoc/UBL-VoidedDocuments-2.0.xsd',
    ];

    public static function exigir(string $xml): void
    {
        $errores = self::errores($xml);
        if ($errores !== []) {
            throw new DocumentoInvalido(MotivoDeDocumento::FormatoNoValido, implode(' | ', array_slice($errores, 0, 3)));
        }
    }

    /** @return list<string> */
    public static function errores(string $xml): array
    {
        $antes = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $documento = new DOMDocument;
            $documento->loadXML($xml, LIBXML_NONET);
            $esquema = self::ARCHIVOS[$documento->documentElement->localName ?? ''] ?? null;
            if ($esquema === null) {
                return ['El documento no tiene un esquema conocido.'];
            }
            $documento->schemaValidate(dirname(__DIR__)."/esquemas/$esquema");

            return array_map(fn (LibXMLError $error): string => trim($error->message), libxml_get_errors());
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($antes);
        }
    }
}
