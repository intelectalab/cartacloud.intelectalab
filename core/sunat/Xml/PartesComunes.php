<?php

namespace Core\Sunat\Xml;

use Core\Sunat\Documentos\Emisor;

final readonly class PartesComunes
{
    public static function firma(Hoja $hoja, Emisor $emisor): void
    {
        $firma = $hoja->grupo($hoja->raiz, 'cac:Signature');
        $hoja->dato($firma, 'cbc:ID', $emisor->ruc);
        $firmante = $hoja->grupo($firma, 'cac:SignatoryParty');
        $hoja->dato($hoja->grupo($firmante, 'cac:PartyIdentification'), 'cbc:ID', $emisor->ruc);
        $hoja->dato($hoja->grupo($firmante, 'cac:PartyName'), 'cbc:Name', $emisor->razonSocial);
        $adjunto = $hoja->grupo($firma, 'cac:DigitalSignatureAttachment');
        $hoja->dato($hoja->grupo($adjunto, 'cac:ExternalReference'), 'cbc:URI', '#FirmaDelEmisor');
    }

    public static function emisorDelResumen(Hoja $hoja, Emisor $emisor): void
    {
        $proveedor = $hoja->grupo($hoja->raiz, 'cac:AccountingSupplierParty');
        $hoja->dato($proveedor, 'cbc:CustomerAssignedAccountID', $emisor->ruc);
        $hoja->dato($proveedor, 'cbc:AdditionalAccountID', '6');
        $hoja->dato($hoja->grupo($hoja->grupo($proveedor, 'cac:Party'), 'cac:PartyLegalEntity'), 'cbc:RegistrationName', $emisor->razonSocial);
    }
}
