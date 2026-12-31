<?php

namespace Core\Sunat\Xml;

use DOMDocument;
use DOMElement;
use DOMException;

final class Hoja
{
    public const array ESPACIOS = [
        'cac' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2',
        'cbc' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2',
        'ds' => 'http://www.w3.org/2000/09/xmldsig#',
        'ext' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2',
        'sac' => 'urn:sunat:names:specification:ubl:peru:schema:xsd:SunatAggregateComponents-1',
    ];

    private const string XMLNS = 'http://www.w3.org/2000/xmlns/';

    public readonly DOMDocument $documento;

    public readonly DOMElement $raiz;

    /**
     * @param  list<string>  $prefijos
     *
     * @throws DOMException
     */
    public function __construct(string $espacio, string $nombre, array $prefijos)
    {
        $this->documento = new DOMDocument('1.0', 'UTF-8');
        $this->raiz = $this->documento->createElementNS($espacio, $nombre);
        $this->documento->appendChild($this->raiz);
        foreach ($prefijos as $prefijo) {
            $this->raiz->setAttributeNS(self::XMLNS, "xmlns:$prefijo", self::ESPACIOS[$prefijo]);
        }
        $this->grupo($this->grupo($this->grupo($this->raiz, 'ext:UBLExtensions'), 'ext:UBLExtension'), 'ext:ExtensionContent');
    }

    public function grupo(DOMElement $padre, string $nombre): DOMElement
    {
        return $this->dato($padre, $nombre, null);
    }

    /** @param  array<string, string>  $atributos */
    public function dato(DOMElement $padre, string $nombre, ?string $texto, array $atributos = []): DOMElement
    {
        $elemento = $this->documento->createElementNS(self::ESPACIOS[explode(':', $nombre)[0]], $nombre);
        if ($texto !== null) {
            $elemento->appendChild($this->documento->createTextNode(self::limpio($texto)));
        }
        foreach ($atributos as $atributo => $valor) {
            $elemento->setAttribute($atributo, $valor);
        }
        $padre->appendChild($elemento);

        return $elemento;
    }

    public function importe(DOMElement $padre, string $nombre, int $centimos): DOMElement
    {
        return $this->dato($padre, $nombre, Importe::enSoles($centimos), ['currencyID' => 'PEN']);
    }

    /** @param  array<string, string>  $datos */
    public function tributo(DOMElement $categoria, Tributo $tributo, array $datos = []): void
    {
        foreach ($datos as $nombre => $texto) {
            $this->dato($categoria, $nombre, $texto, $nombre === 'cbc:PerUnitAmount' ? ['currencyID' => 'PEN'] : []);
        }
        $esquema = $this->grupo($categoria, 'cac:TaxScheme');
        $this->dato($esquema, 'cbc:ID', $tributo->value);
        $this->dato($esquema, 'cbc:Name', $tributo->nombre());
        $this->dato($esquema, 'cbc:TaxTypeCode', $tributo->codigoInternacional());
    }

    public function texto(): string
    {
        return (string) $this->documento->saveXML();
    }

    private static function limpio(string $texto): string
    {
        $permitido = preg_replace('/[^\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+/u', ' ', mb_scrub($texto));

        return trim((string) preg_replace('/\s+/u', ' ', (string) $permitido));
    }
}
