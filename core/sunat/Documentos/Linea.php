<?php

namespace Core\Sunat\Documentos;

final readonly class Linea
{
    public function __construct(
        public string $descripcion,
        public int $cantidadMil,
        public string $unidad,
        public int $valorDeVentaCent,
        public int $igvCent,
        public int $tasaBp,
        public string $afectacion,
        public int $bolsas = 0,
    ) {
        if (! in_array($afectacion, ['10', '20', '30'], true)) {
            throw new DocumentoInvalido(MotivoDeDocumento::AfectacionDesconocida);
        }
        if ($cantidadMil <= 0 || $valorDeVentaCent <= 0) {
            throw new DocumentoInvalido(MotivoDeDocumento::LineaSinImporte);
        }
    }

    public function totalCent(): int
    {
        return $this->valorDeVentaCent + $this->igvCent;
    }
}
