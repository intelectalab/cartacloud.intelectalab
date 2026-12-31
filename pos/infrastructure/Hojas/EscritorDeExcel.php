<?php

namespace Pos\Infrastructure\Hojas;

use RuntimeException;
use ZipArchive;

final class EscritorDeExcel
{
    private const string CABECERA = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

    private const string HOJA = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const string RELACION = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const string PAQUETE = 'http://schemas.openxmlformats.org/package/2006';

    /** @param  non-empty-array<string, array{anchos: list<int>, filas: list<list<string|int|float|null>>}>  $hojas */
    public static function crear(array $hojas): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'hoja') ?: throw new RuntimeException('No se pudo crear el archivo temporal.');
        try {
            $zip = new ZipArchive;
            if ($zip->open($ruta, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('No se pudo crear la hoja de cálculo.');
            }
            foreach (self::partes($hojas) as $nombre => $contenido) {
                $zip->addFromString($nombre, self::CABECERA.$contenido);
            }
            $zip->close();

            return (string) file_get_contents($ruta);
        } finally {
            unlink($ruta);
        }
    }

    /**
     * @param  array<string, array{anchos: list<int>, filas: list<list<string|int|float|null>>}>  $hojas
     * @return array<string, string>
     */
    private static function partes(array $hojas): array
    {
        $partes = [];
        $tipos = '';
        $lista = '';
        $relaciones = '';
        $numero = 0;
        foreach ($hojas as $nombre => $hoja) {
            $numero++;
            $partes["xl/worksheets/sheet$numero.xml"] = self::hoja($hoja['anchos'], $hoja['filas']);
            $tipos .= "<Override PartName=\"/xl/worksheets/sheet$numero.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $lista .= '<sheet name="'.self::texto($nombre)."\" sheetId=\"$numero\" r:id=\"rId$numero\"/>";
            $relaciones .= "<Relationship Id=\"rId$numero\" Type=\"".self::RELACION."/worksheet\" Target=\"worksheets/sheet$numero.xml\"/>";
        }

        return [
            '[Content_Types].xml' => '<Types xmlns="'.self::PAQUETE.'/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'.$tipos.'</Types>',
            '_rels/.rels' => '<Relationships xmlns="'.self::PAQUETE.'/relationships"><Relationship Id="rId1" Type="'.self::RELACION.'/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<workbook xmlns="'.self::HOJA.'" xmlns:r="'.self::RELACION."\"><sheets>$lista</sheets></workbook>",
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="'.self::PAQUETE."/relationships\">$relaciones<Relationship Id=\"rIdEstilos\" Type=\"".self::RELACION.'/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => '<styleSheet xmlns="'.self::HOJA.'"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf fontId="0" xfId="0"/><xf fontId="1" xfId="0" applyFont="1"/></cellXfs></styleSheet>',
            ...$partes,
        ];
    }

    /**
     * @param  list<int>  $anchos
     * @param  list<list<string|int|float|null>>  $filas
     */
    private static function hoja(array $anchos, array $filas): string
    {
        $columnas = '';
        foreach ($anchos as $posicion => $ancho) {
            $columna = $posicion + 1;
            $columnas .= "<col min=\"$columna\" max=\"$columna\" width=\"$ancho\" customWidth=\"1\"/>";
        }
        $contenido = '';
        foreach ($filas as $posicion => $fila) {
            $numero = $posicion + 1;
            $celdas = '';
            foreach ($fila as $columna => $valor) {
                $celdas .= self::celda(self::letra($columna).$numero, $valor, $posicion === 0);
            }
            $contenido .= "<row r=\"$numero\">$celdas</row>";
        }

        return '<worksheet xmlns="'.self::HOJA."\"><sheetViews><sheetView workbookViewId=\"0\"><pane ySplit=\"1\" topLeftCell=\"A2\" activePane=\"bottomLeft\" state=\"frozen\"/></sheetView></sheetViews><cols>$columnas</cols><sheetData>$contenido</sheetData></worksheet>";
    }

    private static function celda(string $lugar, string|int|float|null $valor, bool $enNegrita): string
    {
        $estilo = $enNegrita ? ' s="1"' : '';

        return match (true) {
            $valor === null => '',
            is_int($valor) || is_float($valor) => "<c r=\"$lugar\"$estilo><v>$valor</v></c>",
            default => "<c r=\"$lugar\"$estilo t=\"inlineStr\"><is><t xml:space=\"preserve\">".self::texto($valor).'</t></is></c>',
        };
    }

    private static function letra(int $columna): string
    {
        return chr(ord('A') + $columna);
    }

    private static function texto(string $valor): string
    {
        return htmlspecialchars((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $valor), ENT_XML1 | ENT_QUOTES);
    }
}
