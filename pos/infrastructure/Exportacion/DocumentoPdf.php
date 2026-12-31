<?php

namespace Pos\Infrastructure\Exportacion;

final class DocumentoPdf
{
    private const float ANCHO = 841.89;

    private const float ALTO = 595.28;

    private const float MARGEN = 36.0;

    private const float LETRA = 8.0;

    private const float FILA = 15.0;

    private const float RELLENO = 4.0;

    private const string ANCHOS = '278 278 355 556 556 889 667 191 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 278 278 584 584 584 556 1015 667 667 722 722 667 611 778 722 278 500 667 556 833 722 778 667 778 722 667 611 722 667 944 667 667 611 278 278 278 469 556 333 556 556 500 556 556 278 556 556 222 222 500 222 833 556 556 556 556 333 500 278 556 500 722 500 500 500 334 260 334 584';

    /** @var list<string> */
    private array $paginas = [];

    private string $lienzo = '';

    private float $y = 0.0;

    /** @var array<int, int> */
    private static array $anchos = [];

    private function __construct(private readonly Documento $documento) {}

    public static function escribir(Documento $documento): string
    {
        $pdf = new self($documento);
        $pdf->nuevaPagina();
        $pdf->escribirTexto(self::MARGEN, $documento->titulo, 16, true);
        $pdf->y -= 16;
        foreach ([$documento->empresa, ...$documento->contexto] as $linea) {
            $pdf->escribirTexto(self::MARGEN, $linea, 9);
            $pdf->y -= 12;
        }
        foreach ($documento->hojas as $hoja) {
            $pdf->dibujarHoja($hoja);
        }
        $pdf->paginas[] = $pdf->lienzo;

        return $pdf->armar();
    }

    private function dibujarHoja(Hoja $hoja): void
    {
        if ($this->y - 5 * self::FILA < self::MARGEN + 20) {
            $this->nuevaPagina();
        }
        $this->y -= 14;
        $this->escribirTexto(self::MARGEN, $hoja->nombre, 11, true);
        $this->y -= 8;
        $anchos = self::repartir($hoja);
        $this->dibujarCabecera($hoja, $anchos);
        if ($hoja->filas === []) {
            $this->y -= self::FILA;
            $this->escribirTexto(self::MARGEN + self::RELLENO, 'No hay registros en este periodo.', self::LETRA);
        }
        foreach ($hoja->filas as $fila) {
            if ($this->y - self::FILA < self::MARGEN + 20) {
                $this->nuevaPagina();
                $this->dibujarCabecera($hoja, $anchos);
            }
            $this->y -= self::FILA;
            $this->dibujarFila($hoja, $anchos, array_map(fn (int|string|null $valor, Columna $columna): string => Valores::escrito($valor, $columna->tipo), $fila, $hoja->columnas));
            $this->lienzo .= sprintf("0.88 G 0.4 w %.2F %.2F m %.2F %.2F l S\n", self::MARGEN, $this->y - 4, self::ANCHO - self::MARGEN, $this->y - 4);
        }
        $this->y -= 10;
    }

    /** @param  list<float>  $anchos */
    private function dibujarCabecera(Hoja $hoja, array $anchos): void
    {
        $this->y -= self::FILA;
        $this->lienzo .= sprintf("0.914 0.933 0.961 rg %.2F %.2F %.2F %.2F re f\n", self::MARGEN, $this->y - 4, self::ANCHO - 2 * self::MARGEN, self::FILA);
        $this->dibujarFila($hoja, $anchos, array_map(fn (Columna $columna): string => $columna->titulo, $hoja->columnas), true);
    }

    /**
     * @param  list<float>  $anchos
     * @param  list<string>  $textos
     */
    private function dibujarFila(Hoja $hoja, array $anchos, array $textos, bool $negrita = false): void
    {
        $x = self::MARGEN;
        foreach ($textos as $indice => $texto) {
            $disponible = $anchos[$indice] - 2 * self::RELLENO;
            $ajustado = self::recortar($texto, $disponible, $negrita);
            $inicio = $hoja->columnas[$indice]->tipo->esNumero() ? $x + $anchos[$indice] - self::RELLENO - self::medir($ajustado, self::LETRA, $negrita) : $x + self::RELLENO;
            $this->escribirTexto($inicio, $ajustado, self::LETRA, $negrita);
            $x += $anchos[$indice];
        }
    }

    private function nuevaPagina(): void
    {
        if ($this->lienzo !== '') {
            $this->paginas[] = $this->lienzo;
        }
        $this->lienzo = '';
        $this->y = self::ALTO - self::MARGEN - 12;
    }

    private function escribirTexto(float $x, string $texto, float $letra, bool $negrita = false): void
    {
        $this->lienzo .= self::textoEn($x, $this->y, $texto, $letra, $negrita);
    }

    private static function textoEn(float $x, float $y, string $texto, float $letra, bool $negrita): string
    {
        return sprintf("BT 0.12 g /%s %.1F Tf %.2F %.2F Td (%s) Tj ET\n", $negrita ? 'F2' : 'F1', $letra, $x, $y, self::escapar(self::enWinAnsi($texto)));
    }

    /** @return list<float> */
    private static function repartir(Hoja $hoja): array
    {
        $deseados = [];
        foreach ($hoja->columnas as $indice => $columna) {
            $ancho = self::medir($columna->titulo, self::LETRA, true);
            foreach (array_slice($hoja->filas, 0, 300) as $fila) {
                $ancho = max($ancho, self::medir(Valores::escrito($fila[$indice], $columna->tipo), self::LETRA, false));
            }
            $deseados[] = min(260.0, $ancho) + 2 * self::RELLENO + 2;
        }
        $disponible = self::ANCHO - 2 * self::MARGEN;
        $total = array_sum($deseados);
        if ($total <= $disponible) {
            $sobra = ($disponible - $total) / count($deseados);

            return array_map(fn (float $ancho): float => $ancho + $sobra, $deseados);
        }

        return array_map(fn (float $ancho): float => $ancho * $disponible / $total, $deseados);
    }

    private static function recortar(string $texto, float $disponible, bool $negrita): string
    {
        if (self::medir($texto, self::LETRA, $negrita) <= $disponible) {
            return $texto;
        }
        while ($texto !== '' && self::medir("$texto…", self::LETRA, $negrita) > $disponible) {
            $texto = mb_substr($texto, 0, -1);
        }

        return "$texto…";
    }

    private static function medir(string $texto, float $letra, bool $negrita): float
    {
        self::$anchos = self::$anchos === [] ? array_map(intval(...), explode(' ', self::ANCHOS)) : self::$anchos;
        $plano = strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'ü' => 'u', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N', '—' => '@', '…' => '@']);
        $suma = 0;
        foreach (mb_str_split($plano) as $caracter) {
            $suma += self::$anchos[mb_ord($caracter) - 32] ?? 600;
        }

        return $suma * $letra / 1000 * ($negrita ? 1.07 : 1.0);
    }

    private static function enWinAnsi(string $texto): string
    {
        $visible = (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $texto);

        return (string) mb_convert_encoding($visible, 'Windows-1252', 'UTF-8');
    }

    private static function escapar(string $texto): string
    {
        return strtr($texto, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    }

    private function armar(): string
    {
        $total = count($this->paginas);
        $objetos = [
            '<< /Type /Catalog /Pages 2 0 R /Lang (es-PE) >>',
            '<< /Type /Pages /Count '.$total.' /Kids ['.implode(' ', array_map(fn (int $pagina): string => (6 + 2 * $pagina).' 0 R', range(0, $total - 1))).'] >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            '<< /Title '.self::metadato($this->documento->titulo).' /Author '.self::metadato($this->documento->persona).' /Creator (CartaCloud) /CreationDate (D:'.gmdate('YmdHis', $this->documento->creadoEn->getTimestamp()).'Z) >>',
        ];
        foreach ($this->paginas as $indice => $lienzo) {
            $numero = 'Página '.($indice + 1)." de $total";
            $lienzo .= self::textoEn(self::MARGEN, self::MARGEN - 8, $this->documento->marca(), 7.5, false)
                .self::textoEn(self::ANCHO - self::MARGEN - self::medir($numero, 7.5, false), self::MARGEN - 8, $numero, 7.5, false);
            $comprimido = (string) gzcompress($lienzo);
            $objetos[] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', self::ANCHO, self::ALTO, 7 + 2 * $indice);
            $objetos[] = '<< /Length '.strlen($comprimido)." /Filter /FlateDecode >>\nstream\n$comprimido\nendstream";
        }
        $salida = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $posiciones = '';
        foreach ($objetos as $indice => $objeto) {
            $posiciones .= sprintf("%010d 00000 n \n", strlen($salida));
            $salida .= ($indice + 1)." 0 obj\n$objeto\nendobj\n";
        }
        $inicio = strlen($salida);
        $cantidad = count($objetos) + 1;

        return $salida."xref\n0 $cantidad\n0000000000 65535 f \n{$posiciones}trailer\n<< /Size $cantidad /Root 1 0 R /Info 5 0 R >>\nstartxref\n$inicio\n%%EOF\n";
    }

    private static function metadato(string $texto): string
    {
        return '<FEFF'.strtoupper(bin2hex((string) mb_convert_encoding($texto, 'UTF-16BE', 'UTF-8'))).'>';
    }
}
