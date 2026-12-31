<?php

namespace Core\Sunat\Documentos;

final readonly class LineaDeBaja
{
    public function __construct(public string $tipo, public string $serie, public int $correlativo, public string $motivo) {}
}
