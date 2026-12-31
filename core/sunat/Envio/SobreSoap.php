<?php

namespace Core\Sunat\Envio;

use DOMDocument;
use DOMElement;

final class SobreSoap
{
    private const string SOBRE = 'http://schemas.xmlsoap.org/soap/envelope/';

    private const string SERVICIO = 'http://service.sunat.gob.pe';

    private const string SEGURIDAD = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd';

    /** @param  array<string, string>  $datos */
    public static function armar(string $metodo, array $datos, ClaveSol $clave): string
    {
        $documento = new DOMDocument('1.0', 'UTF-8');
        $sobre = $documento->createElementNS(self::SOBRE, 'soapenv:Envelope');
        $documento->appendChild($sobre);
        $credencial = self::poner(self::poner(self::poner($sobre, self::SOBRE, 'soapenv:Header'), self::SEGURIDAD, 'wsse:Security'), self::SEGURIDAD, 'wsse:UsernameToken');
        self::poner($credencial, self::SEGURIDAD, 'wsse:Username', $clave->usuarioCompleto());
        self::poner($credencial, self::SEGURIDAD, 'wsse:Password', $clave->revelar());
        $pedido = self::poner(self::poner($sobre, self::SOBRE, 'soapenv:Body'), self::SERVICIO, "ser:$metodo");
        foreach ($datos as $nombre => $texto) {
            self::poner($pedido, null, $nombre, $texto);
        }

        return (string) $documento->saveXML();
    }

    private static function poner(DOMElement $padre, ?string $espacio, string $nombre, ?string $texto = null): DOMElement
    {
        $elemento = new DOMElement($nombre, '', $espacio ?? '');
        $padre->appendChild($elemento);
        if ($texto !== null) {
            $elemento->appendChild(new \DOMText($texto));
        }

        return $elemento;
    }
}
