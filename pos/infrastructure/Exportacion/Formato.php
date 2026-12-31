<?php

namespace Pos\Infrastructure\Exportacion;

enum Formato: string
{
    case Excel = 'excel';
    case Pdf = 'pdf';

    public function tipo(): string
    {
        return match ($this) {
            self::Excel => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            self::Pdf => 'application/pdf',
        };
    }

    public function extension(): string
    {
        return $this === self::Excel ? 'xlsx' : 'pdf';
    }

    public function filasComoMaximo(): int
    {
        return config()->integer($this === self::Excel ? 'reportes.filas_por_excel' : 'reportes.filas_por_pdf');
    }

    public function escribir(Documento $documento): string
    {
        return $this === self::Excel ? LibroDeExcel::escribir($documento) : DocumentoPdf::escribir($documento);
    }
}
