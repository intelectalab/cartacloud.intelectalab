<?php

namespace Core\Sunat\Xml;

use Core\Sunat\Documentos\ComunicacionDeBaja;

final readonly class XmlDeBaja
{
    public function __construct(private ComunicacionDeBaja $baja) {}

    public function hoja(): Hoja
    {
        $hoja = new Hoja('urn:sunat:names:specification:ubl:peru:schema:xsd:VoidedDocuments-1', 'VoidedDocuments', ['cac', 'cbc', 'ds', 'ext', 'sac']);
        $hoja->dato($hoja->raiz, 'cbc:UBLVersionID', '2.0');
        $hoja->dato($hoja->raiz, 'cbc:CustomizationID', '1.0');
        $hoja->dato($hoja->raiz, 'cbc:ID', $this->baja->numero());
        $hoja->dato($hoja->raiz, 'cbc:ReferenceDate', $this->baja->emitidosEl->format('Y-m-d'));
        $hoja->dato($hoja->raiz, 'cbc:IssueDate', $this->baja->generadoEl->format('Y-m-d'));
        PartesComunes::firma($hoja, $this->baja->emisor());
        PartesComunes::emisorDelResumen($hoja, $this->baja->emisor());
        foreach ($this->baja->lineas as $posicion => $linea) {
            $grupo = $hoja->grupo($hoja->raiz, 'sac:VoidedDocumentsLine');
            $hoja->dato($grupo, 'cbc:LineID', (string) ($posicion + 1));
            $hoja->dato($grupo, 'cbc:DocumentTypeCode', $linea->tipo);
            $hoja->dato($grupo, 'sac:DocumentSerialID', $linea->serie);
            $hoja->dato($grupo, 'sac:DocumentNumberID', (string) $linea->correlativo);
            $hoja->dato($grupo, 'sac:VoidReasonDescription', mb_substr($linea->motivo, 0, 100));
        }

        return $hoja;
    }
}
