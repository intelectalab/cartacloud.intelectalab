<?php

namespace Core\Sunat\Documentos;

final readonly class LineaDeResumen
{
    public const int ADICIONAR = 1;

    public const int MODIFICAR = 2;

    public const int ANULAR = 3;

    public function __construct(
        public string $tipo,
        public string $numero,
        public ?Receptor $receptor,
        public Totales $totales,
        public int $tasaBp,
        public int $condicion = self::ADICIONAR,
        public ?Modificacion $modificacion = null,
    ) {
        if (! $totales->cuadran()) {
            throw new DocumentoInvalido(MotivoDeDocumento::TotalesDistintos);
        }
    }
}
