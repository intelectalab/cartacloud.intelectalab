<?php

namespace Core\Sunat\Xml;

use Core\Sunat\Documentos\ComunicacionDeBaja;
use Core\Sunat\Documentos\Documento;
use Core\Sunat\Documentos\DocumentoDeVenta;
use Core\Sunat\Documentos\ResumenDiario;
use LogicException;

final readonly class ConstructorDeXml
{
    public function __construct(private ParametrosDelXml $parametros = new ParametrosDelXml) {}

    public function construir(Documento $documento): Hoja
    {
        return match (true) {
            $documento instanceof DocumentoDeVenta => new XmlDeVenta($documento, $this->parametros)->hoja(),
            $documento instanceof ResumenDiario => new XmlDeResumen($documento)->hoja(),
            $documento instanceof ComunicacionDeBaja => new XmlDeBaja($documento)->hoja(),
            default => throw new LogicException('Documento sin formato.'),
        };
    }
}
