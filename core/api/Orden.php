<?php

namespace Core\Api;

final readonly class Orden
{
    /** @param  non-empty-array<string, 'asc'|'desc'>  $columnas */
    public function __construct(public string $lista, public array $columnas, public string $identificador = 'id') {}

    /** @return non-empty-array<string, 'asc'|'desc'> */
    public function completo(): array
    {
        return $this->columnas + [$this->identificador => array_last($this->columnas)];
    }
}
