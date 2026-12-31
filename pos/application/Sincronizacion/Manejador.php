<?php

namespace Pos\Application\Sincronizacion;

interface Manejador
{
    /** @return array<string, mixed> */
    public function guardar(OperacionDelEquipo $operacion): array;
}
