<?php

namespace Core\Sunat\Xml;

use Core\Sunat\Documentos\DocumentoDeVenta;
use Core\Sunat\Documentos\Emisor;
use Core\Sunat\Documentos\Linea;
use Core\Sunat\Documentos\Modificacion;
use DOMElement;

final readonly class XmlDeVenta
{
    private Hoja $hoja;

    public function __construct(private DocumentoDeVenta $documento, private ParametrosDelXml $parametros)
    {
        $nombre = $documento->modificacion === null ? 'Invoice' : 'CreditNote';
        $this->hoja = new Hoja("urn:oasis:names:specification:ubl:schema:xsd:$nombre-2", $nombre, ['cac', 'cbc', 'ds', 'ext']);
    }

    public function hoja(): Hoja
    {
        $raiz = $this->hoja->raiz;
        $this->cabecera($raiz);
        if ($this->documento->modificacion !== null) {
            $this->modificacion($raiz, $this->documento->modificacion);
        }
        PartesComunes::firma($this->hoja, $this->documento->emisor());
        $this->emisor($raiz, $this->documento->emisor());
        $this->receptor($raiz);
        if ($this->documento->modificacion === null) {
            $this->condicionesDeLaVenta($raiz);
        }
        $this->tributos($raiz);
        $this->totales($raiz);
        foreach ($this->documento->lineas as $posicion => $linea) {
            $this->linea($raiz, $posicion + 1, $linea);
        }

        return $this->hoja;
    }

    private function cabecera(DOMElement $raiz): void
    {
        $this->hoja->dato($raiz, 'cbc:UBLVersionID', '2.1');
        $this->hoja->dato($raiz, 'cbc:CustomizationID', '2.0');
        $this->hoja->dato($raiz, 'cbc:ID', $this->documento->numero());
        $this->hoja->dato($raiz, 'cbc:IssueDate', $this->documento->emitidoEn->format('Y-m-d'));
        $this->hoja->dato($raiz, 'cbc:IssueTime', $this->documento->emitidoEn->format('H:i:s'));
        if ($this->documento->modificacion === null) {
            $this->hoja->dato($raiz, 'cbc:InvoiceTypeCode', $this->documento->tipo, ['listID' => '0101']);
        }
        $this->hoja->dato($raiz, 'cbc:Note', MontoEnLetras::deCentimos($this->documento->totales->importeCent), ['languageLocaleID' => '1000']);
        $this->hoja->dato($raiz, 'cbc:DocumentCurrencyCode', 'PEN');
    }

    private function modificacion(DOMElement $raiz, Modificacion $modificacion): void
    {
        $respuesta = $this->hoja->grupo($raiz, 'cac:DiscrepancyResponse');
        $this->hoja->dato($respuesta, 'cbc:ReferenceID', $modificacion->numero);
        $this->hoja->dato($respuesta, 'cbc:ResponseCode', $modificacion->codigo);
        $this->hoja->dato($respuesta, 'cbc:Description', $modificacion->motivo);
        $referencia = $this->hoja->grupo($this->hoja->grupo($raiz, 'cac:BillingReference'), 'cac:InvoiceDocumentReference');
        $this->hoja->dato($referencia, 'cbc:ID', $modificacion->numero);
        $this->hoja->dato($referencia, 'cbc:DocumentTypeCode', $modificacion->tipo);
    }

    private function emisor(DOMElement $raiz, Emisor $emisor): void
    {
        $parte = $this->hoja->grupo($this->hoja->grupo($raiz, 'cac:AccountingSupplierParty'), 'cac:Party');
        $this->hoja->dato($this->hoja->grupo($parte, 'cac:PartyIdentification'), 'cbc:ID', $emisor->ruc, ['schemeID' => '6']);
        if (trim($emisor->nombreComercial ?? '') !== '') {
            $this->hoja->dato($this->hoja->grupo($parte, 'cac:PartyName'), 'cbc:Name', $emisor->nombreComercial);
        }
        $entidad = $this->hoja->grupo($parte, 'cac:PartyLegalEntity');
        $this->hoja->dato($entidad, 'cbc:RegistrationName', $emisor->razonSocial);
        $domicilio = $this->hoja->grupo($entidad, 'cac:RegistrationAddress');
        if ($emisor->ubigeo !== null) {
            $this->hoja->dato($domicilio, 'cbc:ID', $emisor->ubigeo);
        }
        $this->hoja->dato($domicilio, 'cbc:AddressTypeCode', $emisor->codigoDeEstablecimiento);
        $this->hoja->dato($this->hoja->grupo($domicilio, 'cac:AddressLine'), 'cbc:Line', $emisor->direccion);
        $this->hoja->dato($this->hoja->grupo($domicilio, 'cac:Country'), 'cbc:IdentificationCode', 'PE');
    }

    private function receptor(DOMElement $raiz): void
    {
        $receptor = $this->documento->receptor;
        $sinDocumento = $this->parametros->documentoSinCliente;
        $parte = $this->hoja->grupo($this->hoja->grupo($raiz, 'cac:AccountingCustomerParty'), 'cac:Party');
        $this->hoja->dato($this->hoja->grupo($parte, 'cac:PartyIdentification'), 'cbc:ID', $receptor->numero ?? $sinDocumento, [
            'schemeID' => $receptor->tipoDeDocumento ?? $sinDocumento,
        ]);
        $entidad = $this->hoja->grupo($parte, 'cac:PartyLegalEntity');
        $nombre = trim($receptor->nombre ?? '');
        $this->hoja->dato($entidad, 'cbc:RegistrationName', $nombre === '' ? $this->parametros->nombreSinCliente : $nombre);
        if (trim($receptor->direccion ?? '') !== '') {
            $domicilio = $this->hoja->grupo($entidad, 'cac:RegistrationAddress');
            $this->hoja->dato($this->hoja->grupo($domicilio, 'cac:AddressLine'), 'cbc:Line', $receptor?->direccion);
        }
    }

    private function condicionesDeLaVenta(DOMElement $raiz): void
    {
        if ($this->documento->tipo === DocumentoDeVenta::FACTURA) {
            $pago = $this->hoja->grupo($raiz, 'cac:PaymentTerms');
            $this->hoja->dato($pago, 'cbc:ID', 'FormaPago');
            $this->hoja->dato($pago, 'cbc:PaymentMeansID', 'Contado');
        }
        if ($this->documento->totales->recargoCent > 0) {
            $cargo = $this->hoja->grupo($raiz, 'cac:AllowanceCharge');
            $this->hoja->dato($cargo, 'cbc:ChargeIndicator', 'true');
            $this->hoja->dato($cargo, 'cbc:AllowanceChargeReasonCode', $this->parametros->codigoDelRecargo);
            $this->hoja->importe($cargo, 'cbc:Amount', $this->documento->totales->recargoCent);
            $this->hoja->importe($cargo, 'cbc:BaseAmount', $this->documento->totales->valorDeVentaCent());
        }
    }

    private function tributos(DOMElement $raiz): void
    {
        $totales = $this->documento->totales;
        $grupo = $this->hoja->grupo($raiz, 'cac:TaxTotal');
        $this->hoja->importe($grupo, 'cbc:TaxAmount', $totales->tributosCent());
        foreach ([
            [Tributo::Igv, $totales->gravadoCent, $totales->igvCent],
            [Tributo::Exonerado, $totales->exoneradoCent, 0],
            [Tributo::Inafecto, $totales->inafectoCent, 0],
        ] as [$tributo, $baseCent, $montoCent]) {
            if ($baseCent > 0) {
                $parte = $this->hoja->grupo($grupo, 'cac:TaxSubtotal');
                $this->hoja->importe($parte, 'cbc:TaxableAmount', $baseCent);
                $this->hoja->importe($parte, 'cbc:TaxAmount', $montoCent);
                $this->hoja->tributo($this->hoja->grupo($parte, 'cac:TaxCategory'), $tributo);
            }
        }
        if ($totales->icbperCent > 0) {
            $parte = $this->hoja->grupo($grupo, 'cac:TaxSubtotal');
            $this->hoja->importe($parte, 'cbc:TaxAmount', $totales->icbperCent);
            $this->hoja->tributo($this->hoja->grupo($parte, 'cac:TaxCategory'), Tributo::Icbper);
        }
    }

    private function totales(DOMElement $raiz): void
    {
        $totales = $this->documento->totales;
        $grupo = $this->hoja->grupo($raiz, 'cac:LegalMonetaryTotal');
        $this->hoja->importe($grupo, 'cbc:LineExtensionAmount', $totales->valorDeVentaCent());
        $this->hoja->importe($grupo, 'cbc:TaxInclusiveAmount', $totales->valorDeVentaCent() + $totales->tributosCent());
        if ($totales->recargoCent > 0) {
            $this->hoja->importe($grupo, 'cbc:ChargeTotalAmount', $totales->recargoCent);
        }
        $this->hoja->importe($grupo, 'cbc:PayableAmount', $totales->importeCent);
    }

    private function linea(DOMElement $raiz, int $orden, Linea $linea): void
    {
        $esNota = $this->documento->modificacion !== null;
        $icbperCent = $linea->bolsas * $this->montoPorBolsaCent();
        $grupo = $this->hoja->grupo($raiz, $esNota ? 'cac:CreditNoteLine' : 'cac:InvoiceLine');
        $this->hoja->dato($grupo, 'cbc:ID', (string) $orden);
        $this->hoja->dato($grupo, $esNota ? 'cbc:CreditedQuantity' : 'cbc:InvoicedQuantity', Importe::cantidad($linea->cantidadMil), ['unitCode' => $linea->unidad]);
        $this->hoja->importe($grupo, 'cbc:LineExtensionAmount', $linea->valorDeVentaCent);
        $referencia = $this->hoja->grupo($this->hoja->grupo($grupo, 'cac:PricingReference'), 'cac:AlternativeConditionPrice');
        $this->hoja->dato($referencia, 'cbc:PriceAmount', Importe::unitario($linea->totalCent(), $linea->cantidadMil), ['currencyID' => 'PEN']);
        $this->hoja->dato($referencia, 'cbc:PriceTypeCode', '01');

        $tributos = $this->hoja->grupo($grupo, 'cac:TaxTotal');
        $this->hoja->importe($tributos, 'cbc:TaxAmount', $linea->igvCent + $icbperCent);
        $parte = $this->hoja->grupo($tributos, 'cac:TaxSubtotal');
        $this->hoja->importe($parte, 'cbc:TaxableAmount', $linea->valorDeVentaCent);
        $this->hoja->importe($parte, 'cbc:TaxAmount', $linea->igvCent);
        $this->hoja->tributo($this->hoja->grupo($parte, 'cac:TaxCategory'), Tributo::de($linea->afectacion), [
            'cbc:Percent' => Importe::tasa($linea->tasaBp), 'cbc:TaxExemptionReasonCode' => $linea->afectacion,
        ]);
        if ($icbperCent > 0) {
            $parte = $this->hoja->grupo($tributos, 'cac:TaxSubtotal');
            $this->hoja->importe($parte, 'cbc:TaxAmount', $icbperCent);
            $this->hoja->dato($parte, 'cbc:BaseUnitMeasure', (string) $linea->bolsas, ['unitCode' => 'NIU']);
            $this->hoja->tributo($this->hoja->grupo($parte, 'cac:TaxCategory'), Tributo::Icbper, [
                'cbc:PerUnitAmount' => Importe::enSoles($this->montoPorBolsaCent()),
            ]);
        }

        $this->hoja->dato($this->hoja->grupo($grupo, 'cac:Item'), 'cbc:Description', mb_substr($linea->descripcion, 0, 500));
        $this->hoja->dato($this->hoja->grupo($grupo, 'cac:Price'), 'cbc:PriceAmount', Importe::unitario($linea->valorDeVentaCent, $linea->cantidadMil), ['currencyID' => 'PEN']);
    }

    private function montoPorBolsaCent(): int
    {
        $bolsas = array_sum(array_map(fn (Linea $linea): int => $linea->bolsas, $this->documento->lineas));

        return $bolsas === 0 ? 0 : intdiv($this->documento->totales->icbperCent, $bolsas);
    }
}
