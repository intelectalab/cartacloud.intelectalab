<?php

declare(strict_types=1);

namespace Pos\Domain\Eventos;

final readonly class LineaCotizada
{
    public function __construct(
        public int $precioUnitCent,
        public int $cantidadMil,
        public string $afectacionIgv,
        public ?int $costoUnitMc,
    ) {}
}
