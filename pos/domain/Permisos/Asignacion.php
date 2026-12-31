<?php

declare(strict_types=1);

namespace Pos\Domain\Permisos;

final readonly class Asignacion
{
    /** @param  list<Capacidad>  $capacidades */
    public function __construct(
        public int $rolId,
        public ?int $localId,
        public array $capacidades,
        public Topes $topes,
        public bool $pidePin = true,
        public bool $autorizaLoPropio = true,
    ) {}
}
