<?php

namespace Pos\Infrastructure\Exportacion;

final readonly class Hoja
{
    /**
     * @param  list<Columna>  $columnas
     * @param  list<list<int|string|null>>  $filas
     */
    public function __construct(public string $nombre, public array $columnas, public array $filas) {}
}
