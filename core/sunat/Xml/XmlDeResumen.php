<?php

namespace Core\Sunat\Xml;

use Core\Sunat\Documentos\LineaDeResumen;
use Core\Sunat\Documentos\ResumenDiario;
use DOMElement;

final readonly class XmlDeResumen
{
    public function __construct(private ResumenDiario $resumen) {}

    public function hoja(): Hoja
    {
        $hoja = new Hoja('urn:sunat:names:specification:ubl:peru:schema:xsd:SummaryDocuments-1', 'SummaryDocuments', ['cac', 'cbc', 'ds', 'ext', 'sac']);
        $hoja->dato($hoja->raiz, 'cbc:UBLVersionID', '2.0');
        $hoja->dato($hoja->raiz, 'cbc:CustomizationID', '1.1');
        $hoja->dato($hoja->raiz, 'cbc:ID', $this->resumen->numero());
        $hoja->dato($hoja->raiz, 'cbc:ReferenceDate', $this->resumen->emitidosEl->format('Y-m-d'));
        $hoja->dato($hoja->raiz, 'cbc:IssueDate', $this->resumen->generadoEl->format('Y-m-d'));
        PartesComunes::firma($hoja, $this->resumen->emisor());
        PartesComunes::emisorDelResumen($hoja, $this->resumen->emisor());
        foreach ($this->resumen->lineas as $posicion => $linea) {
            $this->linea($hoja, $posicion + 1, $linea);
        }

        return $hoja;
    }

    private function linea(Hoja $hoja, int $orden, LineaDeResumen $linea): void
    {
        $grupo = $hoja->grupo($hoja->raiz, 'sac:SummaryDocumentsLine');
        $hoja->dato($grupo, 'cbc:LineID', (string) $orden);
        $hoja->dato($grupo, 'cbc:DocumentTypeCode', $linea->tipo);
        $hoja->dato($grupo, 'cbc:ID', $linea->numero);
        if ($linea->receptor !== null) {
            $cliente = $hoja->grupo($grupo, 'cac:AccountingCustomerParty');
            $hoja->dato($cliente, 'cbc:CustomerAssignedAccountID', $linea->receptor->numero);
            $hoja->dato($cliente, 'cbc:AdditionalAccountID', $linea->receptor->tipoDeDocumento);
            if (trim($linea->receptor->nombre) !== '') {
                $hoja->dato($hoja->grupo($hoja->grupo($cliente, 'cac:Party'), 'cac:PartyLegalEntity'), 'cbc:RegistrationName', $linea->receptor->nombre);
            }
        }
        if ($linea->modificacion !== null) {
            $referencia = $hoja->grupo($hoja->grupo($grupo, 'cac:BillingReference'), 'cac:InvoiceDocumentReference');
            $hoja->dato($referencia, 'cbc:ID', $linea->modificacion->numero);
            $hoja->dato($referencia, 'cbc:DocumentTypeCode', $linea->modificacion->tipo);
        }
        $hoja->dato($hoja->grupo($grupo, 'cac:Status'), 'cbc:ConditionCode', (string) $linea->condicion);
        $hoja->importe($grupo, 'sac:TotalAmount', $linea->totales->importeCent);
        foreach (['01' => $linea->totales->gravadoCent, '02' => $linea->totales->exoneradoCent, '03' => $linea->totales->inafectoCent] as $clase => $montoCent) {
            if ($montoCent > 0) {
                $pago = $hoja->grupo($grupo, 'sac:BillingPayment');
                $hoja->importe($pago, 'cbc:PaidAmount', $montoCent);
                $hoja->dato($pago, 'cbc:InstructionID', (string) $clase);
            }
        }
        if ($linea->totales->recargoCent > 0) {
            $cargo = $hoja->grupo($grupo, 'cac:AllowanceCharge');
            $hoja->dato($cargo, 'cbc:ChargeIndicator', 'true');
            $hoja->importe($cargo, 'cbc:Amount', $linea->totales->recargoCent);
        }
        $this->tributo($hoja, $grupo, Tributo::Igv, $linea->totales->igvCent, ['cbc:Percent' => Importe::tasa($linea->tasaBp)]);
        if ($linea->totales->icbperCent > 0) {
            $this->tributo($hoja, $grupo, Tributo::Icbper, $linea->totales->icbperCent, []);
        }
    }

    /** @param  array<string, string>  $datos */
    private function tributo(Hoja $hoja, DOMElement $grupo, Tributo $tributo, int $montoCent, array $datos): void
    {
        $total = $hoja->grupo($grupo, 'cac:TaxTotal');
        $hoja->importe($total, 'cbc:TaxAmount', $montoCent);
        $parte = $hoja->grupo($total, 'cac:TaxSubtotal');
        $hoja->importe($parte, 'cbc:TaxAmount', $montoCent);
        $hoja->tributo($hoja->grupo($parte, 'cac:TaxCategory'), $tributo, $datos);
    }
}
