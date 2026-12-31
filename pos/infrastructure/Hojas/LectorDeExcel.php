<?php

namespace Pos\Infrastructure\Hojas;

use DOMDocument;
use DOMElement;
use DOMXPath;
use ZipArchive;

final class LectorDeExcel
{
    private const int BYTES_POR_PARTE = 20_000_000;

    private const int COLUMNAS = 26;

    /**
     * @return array<string, array<int, array<int, string>>>
     */
    public static function leer(string $contenido): array
    {
        $ruta = tempnam(sys_get_temp_dir(), 'hoja') ?: throw new HojaIlegible;
        file_put_contents($ruta, $contenido);
        $zip = new ZipArchive;
        try {
            if ($zip->open($ruta, ZipArchive::RDONLY) !== true) {
                throw new HojaIlegible;
            }
            $textos = $zip->locateName('xl/sharedStrings.xml') === false ? [] : self::textos(self::parte($zip, 'xl/sharedStrings.xml'));
            $destinos = [];
            foreach (self::nodos(self::parte($zip, 'xl/_rels/workbook.xml.rels'), '//*[local-name()="Relationship"]') as $relacion) {
                $destinos[$relacion->getAttribute('Id')] = self::rutaDe($relacion->getAttribute('Target'));
            }
            $hojas = [];
            foreach (self::nodos(self::parte($zip, 'xl/workbook.xml'), '//*[local-name()="sheet"]') as $hoja) {
                $id = $hoja->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
                $hojas[trim($hoja->getAttribute('name'))] = self::filas(self::parte($zip, $destinos[$id] ?? ''), $textos);
            }

            return $hojas === [] ? throw new HojaIlegible : $hojas;
        } finally {
            if ($zip->filename !== '') {
                $zip->close();
            }
            unlink($ruta);
        }
    }

    private static function parte(ZipArchive $zip, string $nombre): DOMDocument
    {
        $datos = $zip->statName($nombre);
        $contenido = $datos === false || $datos['size'] > self::BYTES_POR_PARTE ? false : $zip->getFromName($nombre, self::BYTES_POR_PARTE);
        if ($contenido === false || $contenido === '' || stripos($contenido, '<!DOCTYPE') !== false) {
            throw new HojaIlegible;
        }
        $documento = new DOMDocument;
        $anterior = libxml_use_internal_errors(true);
        $leido = $documento->loadXML($contenido, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);

        return $leido ? $documento : throw new HojaIlegible;
    }

    /** @return list<string> */
    private static function textos(DOMDocument $documento): array
    {
        return array_map(self::textoDe(...), self::nodos($documento, '/*/*[local-name()="si"]'));
    }

    /**
     * @param  list<string>  $textos
     * @return array<int, array<int, string>>
     */
    private static function filas(DOMDocument $documento, array $textos): array
    {
        $filas = [];
        $numero = 0;
        foreach (self::nodos($documento, '//*[local-name()="sheetData"]/*[local-name()="row"]') as $fila) {
            $numero = (int) $fila->getAttribute('r') ?: $numero + 1;
            $columna = -1;
            foreach ($fila->childNodes as $celda) {
                if (! $celda instanceof DOMElement || $celda->localName !== 'c') {
                    continue;
                }
                $columna = self::columnaDe($celda->getAttribute('r')) ?? $columna + 1;
                $valor = trim(self::valorDe($celda, $textos));
                if ($valor !== '' && $columna < self::COLUMNAS) {
                    $filas[$numero][$columna] = $valor;
                }
            }
        }

        return $filas;
    }

    /** @param  list<string>  $textos */
    private static function valorDe(DOMElement $celda, array $textos): string
    {
        $tipo = $celda->getAttribute('t');
        if ($tipo === 'inlineStr') {
            return self::textoDe($celda);
        }
        $valor = '';
        foreach ($celda->childNodes as $hijo) {
            $valor = $hijo->localName === 'v' ? $hijo->textContent : $valor;
        }

        return match ($tipo) {
            's' => $textos[(int) $valor] ?? '',
            'b' => $valor === '1' ? 'Sí' : 'No',
            'e' => '#ERROR',
            default => $valor,
        };
    }

    private static function textoDe(DOMElement $elemento): string
    {
        $texto = '';
        foreach ($elemento->getElementsByTagNameNS('*', 't') as $parte) {
            $texto .= $parte->parentNode?->localName === 'rPh' ? '' : $parte->textContent;
        }

        return $texto;
    }

    private static function columnaDe(string $lugar): ?int
    {
        if (preg_match('/^([A-Z]{1,3})\d+$/', $lugar, $partes) !== 1) {
            return null;
        }
        $columna = 0;
        foreach (str_split($partes[1]) as $letra) {
            $columna = $columna * 26 + ord($letra) - ord('A') + 1;
        }

        return $columna - 1;
    }

    private static function rutaDe(string $destino): string
    {
        return str_starts_with($destino, '/') ? ltrim($destino, '/') : "xl/$destino";
    }

    /** @return list<DOMElement> */
    private static function nodos(DOMDocument $documento, string $ruta): array
    {
        $encontrados = new DOMXPath($documento)->query($ruta);

        return array_values(array_filter($encontrados === false ? [] : iterator_to_array($encontrados), fn ($nodo): bool => $nodo instanceof DOMElement));
    }
}
