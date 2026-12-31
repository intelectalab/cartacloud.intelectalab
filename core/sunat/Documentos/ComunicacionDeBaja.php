<?php

namespace Core\Sunat\Documentos;

use DateTimeImmutable;

final readonly class ComunicacionDeBaja implements Documento
{
    public const int MAXIMO_DE_LINEAS = 500;

    /** @param  list<LineaDeBaja>  $lineas */
    public function __construct(
        private Emisor $emisor,
        public DateTimeImmutable $emitidosEl,
        public DateTimeImmutable $generadoEl,
        public int $correlativo,
        public array $lineas,
    ) {
        if ($lineas === []) {
            throw new DocumentoInvalido(MotivoDeDocumento::SinLineas);
        }
        if (count($lineas) > self::MAXIMO_DE_LINEAS || $correlativo < 1 || $correlativo > 99_999) {
            throw new DocumentoInvalido(MotivoDeDocumento::NumeracionInvalida);
        }
    }

    public function emisor(): Emisor
    {
        return $this->emisor;
    }

    public function numero(): string
    {
        return "RA-{$this->generadoEl->format('Ymd')}-$this->correlativo";
    }

    public function archivo(): string
    {
        return "{$this->emisor->ruc}-{$this->numero()}";
    }
}
