<?php

namespace Core\Sunat\Firma;

use Core\Sunat\Xml\Hoja;

final readonly class Firmador
{
    private const string CANONICO = 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315';

    private const string ALGORITMO_DE_FIRMA = 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256';

    private const string ALGORITMO_DE_RESUMEN = 'http://www.w3.org/2001/04/xmlenc#sha256';

    public function firmar(Hoja $hoja, string $archivo, Certificado $certificado): DocumentoFirmado
    {
        $resumen = base64_encode(hash('sha256', (string) $hoja->documento->C14N(), true));
        $lugar = $hoja->documento->getElementsByTagNameNS(Hoja::ESPACIOS['ext'], 'ExtensionContent')->item(0);
        $firma = $hoja->grupo($lugar ?? $hoja->raiz, 'ds:Signature');
        $firma->setAttribute('Id', 'FirmaDelEmisor');
        $informacion = $hoja->grupo($firma, 'ds:SignedInfo');
        $hoja->dato($informacion, 'ds:CanonicalizationMethod', null, ['Algorithm' => self::CANONICO]);
        $hoja->dato($informacion, 'ds:SignatureMethod', null, ['Algorithm' => self::ALGORITMO_DE_FIRMA]);
        $referencia = $hoja->dato($informacion, 'ds:Reference', null, ['URI' => '']);
        $hoja->dato($hoja->grupo($referencia, 'ds:Transforms'), 'ds:Transform', null, ['Algorithm' => 'http://www.w3.org/2000/09/xmldsig#enveloped-signature']);
        $hoja->dato($referencia, 'ds:DigestMethod', null, ['Algorithm' => self::ALGORITMO_DE_RESUMEN]);
        $hoja->dato($referencia, 'ds:DigestValue', $resumen);
        $hoja->dato($firma, 'ds:SignatureValue', base64_encode($certificado->firmar((string) $informacion->C14N())));
        $hoja->dato($hoja->grupo($hoja->grupo($firma, 'ds:KeyInfo'), 'ds:X509Data'), 'ds:X509Certificate', $certificado->enBase64());

        return new DocumentoFirmado($archivo, $hoja->texto(), $resumen);
    }
}
