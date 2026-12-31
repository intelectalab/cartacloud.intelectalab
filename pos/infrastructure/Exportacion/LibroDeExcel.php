<?php

namespace Pos\Infrastructure\Exportacion;

use Pos\Domain\Reportes\TipoDeDato;
use RuntimeException;
use ZipArchive;

final class LibroDeExcel
{
    private const string ESPACIO = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const string RELACIONES = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const int NORMAL = 0;

    private const int TITULO = 1;

    private const int CABECERA = 2;

    private const int TEXTO = 3;

    private const int CON_PREFIJO = 4;

    private const array ESTILOS = [
        'Entero' => 5, 'Soles' => 6, 'Milesimas' => 7, 'CostoFino' => 8, 'Porcentaje' => 9, 'Horas' => 10, 'Dia' => 11, 'Momento' => 12,
    ];

    private const array FORMATOS = [
        5 => '#,##0', 6 => '"S/" #,##0.00', 7 => '#,##0.###', 8 => '"S/" #,##0.00000', 9 => '0.00%', 10 => '#,##0.00', 11 => 'dd/mm/yyyy', 12 => 'dd/mm/yyyy hh:mm',
    ];

    public static function escribir(Documento $documento): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'cc-');
        $libro = new ZipArchive;
        if ($ruta === false || $libro->open($ruta, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo preparar el archivo de Excel.');
        }
        try {
            foreach (self::partes($documento) as $nombre => $contenido) {
                $libro->addFromString($nombre, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.$contenido);
            }
            $libro->close();

            return (string) file_get_contents($ruta);
        } finally {
            unlink($ruta);
        }
    }

    /** @return array<string, string> */
    private static function partes(Documento $documento): array
    {
        $hojas = '';
        $relaciones = '';
        $tipos = '';
        $partes = [];
        $usados = [];
        foreach ($documento->hojas as $posicion => $hoja) {
            $numero = $posicion + 1;
            $nombre = self::nombreDeHoja($hoja->nombre, $usados);
            $usados[] = mb_strtolower($nombre);
            $hojas .= '<sheet name="'.self::limpio($nombre)."\" sheetId=\"$numero\" r:id=\"r$numero\"/>";
            $relaciones .= "<Relationship Id=\"r$numero\" Type=\"".self::RELACIONES."/worksheet\" Target=\"worksheets/sheet$numero.xml\"/>";
            $tipos .= "<Override PartName=\"/xl/worksheets/sheet$numero.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $partes["xl/worksheets/sheet$numero.xml"] = self::hoja($documento, $hoja);
        }
        $persona = self::limpio($documento->persona);
        $creado = gmdate('Y-m-d\TH:i:s\Z', $documento->creadoEn->getTimestamp());

        return [
            '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'.$tipos.'</Types>',
            '_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="r1" Type="'.self::RELACIONES.'/officeDocument" Target="xl/workbook.xml"/><Relationship Id="r2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>',
            'docProps/core.xml' => '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:title>'.self::limpio($documento->titulo)."</dc:title><dc:creator>$persona</dc:creator><cp:lastModifiedBy>$persona</cp:lastModifiedBy><dcterms:created xsi:type=\"dcterms:W3CDTF\">$creado</dcterms:created></cp:coreProperties>",
            'xl/workbook.xml' => '<workbook xmlns="'.self::ESPACIO.'" xmlns:r="'.self::RELACIONES."\"><sheets>$hojas</sheets></workbook>",
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$relaciones.'<Relationship Id="estilos" Type="'.self::RELACIONES.'/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => self::estilos(),
            ...$partes,
        ];
    }

    private static function hoja(Documento $documento, Hoja $hoja): string
    {
        $filas = [
            [self::texto($documento->titulo, self::TITULO)],
            ...array_map(fn (string $linea): array => [self::texto($linea)], [$documento->empresa, ...$documento->contexto, $documento->marca()]),
            [],
            array_map(fn (Columna $columna): string => self::texto($columna->titulo, self::CABECERA), $hoja->columnas),
        ];
        $cabecera = count($filas);
        foreach ($hoja->filas as $fila) {
            $filas[] = array_map(fn (int|string|null $valor, Columna $columna): string => self::celda($valor, $columna->tipo), $fila, $hoja->columnas);
        }
        $xml = '';
        foreach ($filas as $indice => $celdas) {
            $numero = $indice + 1;
            $xml .= "<row r=\"$numero\">";
            foreach ($celdas as $columna => $celda) {
                $xml .= $celda === '' ? '' : str_replace('<c ', '<c r="'.self::letra($columna).$numero.'" ', $celda);
            }
            $xml .= '</row>';
        }
        $anchos = '';
        foreach ($hoja->columnas as $indice => $columna) {
            $numero = $indice + 1;
            $anchos .= "<col min=\"$numero\" max=\"$numero\" width=\"".self::ancho($hoja, $indice, $columna).'" customWidth="1"/>';
        }
        $ultima = self::letra(count($hoja->columnas) - 1).max($cabecera, count($filas));
        $debajo = $cabecera + 1;

        return '<worksheet xmlns="'.self::ESPACIO."\"><sheetViews><sheetView workbookViewId=\"0\"><pane ySplit=\"$cabecera\" topLeftCell=\"A$debajo\" activePane=\"bottomLeft\" state=\"frozen\"/></sheetView></sheetViews><cols>$anchos</cols><sheetData>$xml</sheetData><autoFilter ref=\"A$cabecera:$ultima\"/><headerFooter><oddFooter>&amp;L".self::limpio(str_replace('&', '&&', $documento->marca())).'</oddFooter></headerFooter></worksheet>';
    }

    private static function celda(int|string|null $valor, TipoDeDato $tipo): string
    {
        if ($valor === null) {
            return '';
        }
        $numero = Valores::numeroDeExcel($valor, $tipo);

        return $numero === null
            ? self::texto(Valores::escrito($valor, $tipo), self::TEXTO)
            : '<c s="'.self::ESTILOS[$tipo->name]."\"><v>$numero</v></c>";
    }

    private static function texto(string $texto, int $estilo = self::NORMAL): string
    {
        $parecidoAFormula = preg_match('/\A[\s\x00]*[=+\-@\t\r]/u', $texto) === 1;
        $estilo = $parecidoAFormula ? self::CON_PREFIJO : $estilo;

        return "<c s=\"$estilo\" t=\"inlineStr\"><is><t xml:space=\"preserve\">".self::limpio($texto).'</t></is></c>';
    }

    private static function ancho(Hoja $hoja, int $indice, Columna $columna): int
    {
        $largos = array_map(fn (array $fila): int => mb_strlen(Valores::escrito($fila[$indice], $columna->tipo)), array_slice($hoja->filas, 0, 200));

        return min(60, max(10, mb_strlen($columna->titulo) + 4, ...$largos) + 2);
    }

    private static function letra(int $indice): string
    {
        return $indice < 26 ? chr(65 + $indice) : self::letra(intdiv($indice, 26) - 1).chr(65 + $indice % 26);
    }

    /** @param  list<string>  $usados */
    private static function nombreDeHoja(string $nombre, array $usados): string
    {
        $base = mb_substr(trim((string) preg_replace('/[\\\\\/?*\[\]:\']/u', ' ', $nombre)), 0, 28);
        $elegido = $base;
        for ($vez = 2; in_array(mb_strtolower($elegido), $usados, true); $vez++) {
            $elegido = "$base $vez";
        }

        return $elegido;
    }

    private static function limpio(string $texto): string
    {
        return htmlspecialchars((string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $texto), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function estilos(): string
    {
        $formatos = '';
        $celdas = '';
        foreach (self::FORMATOS as $estilo => $formato) {
            $id = 160 + $estilo;
            $formatos .= "<numFmt numFmtId=\"$id\" formatCode=\"".self::limpio($formato).'"/>';
            $celdas .= "<xf numFmtId=\"$id\" fontId=\"0\" fillId=\"0\" borderId=\"0\" xfId=\"0\" applyNumberFormat=\"1\"/>";
        }
        $total = count(self::FORMATOS);
        $basica = 'fillId="0" borderId="0" xfId="0"';

        return '<styleSheet xmlns="'.self::ESPACIO."\"><numFmts count=\"$total\">$formatos</numFmts>"
            .'<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="15"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE9EEF5"/></patternFill></fill></fills>'
            .'<borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="'.(5 + $total).'">'
            ."<xf numFmtId=\"0\" fontId=\"0\" $basica/><xf numFmtId=\"0\" fontId=\"1\" $basica applyFont=\"1\"/>"
            .'<xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            ."<xf numFmtId=\"49\" fontId=\"0\" $basica applyNumberFormat=\"1\"/><xf numFmtId=\"49\" fontId=\"0\" $basica quotePrefix=\"1\" applyNumberFormat=\"1\"/>"
            .$celdas.'</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }
}
