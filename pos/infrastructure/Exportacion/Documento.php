<?php

namespace Pos\Infrastructure\Exportacion;

use DateTimeImmutable;

final readonly class Documento
{
    /**
     * @param  list<string>  $contexto
     * @param  list<Hoja>  $hojas
     */
    public function __construct(
        public string $titulo,
        public string $empresa,
        public array $contexto,
        public string $persona,
        public DateTimeImmutable $creadoEn,
        public array $hojas,
    ) {}

    public function filas(): int
    {
        return array_sum(array_map(fn (Hoja $hoja): int => count($hoja->filas), $this->hojas));
    }

    public function marca(): string
    {
        return "Descargado por $this->persona el ".$this->creadoEn->format('d/m/Y \a \l\a\s H:i');
    }
}
