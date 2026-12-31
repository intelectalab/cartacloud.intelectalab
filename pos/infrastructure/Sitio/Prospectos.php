<?php

namespace Pos\Infrastructure\Sitio;

final class Prospectos
{
    /** @param  array<string, mixed>  $datos */
    public static function guardar(array $datos): void
    {
        Prospecto::query()->insert($datos);
    }
}
