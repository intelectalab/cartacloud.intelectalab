<?php

namespace Pos\Infrastructure\Suscripcion;

use Illuminate\Support\Facades\DB;

final class Feriado
{
    /** @return array<string, string> */
    public static function entre(string $desde, string $hasta): array
    {
        $feriados = [];
        foreach (DB::table('feriado')->whereNull('retirado_en')->whereBetween('fecha', [$desde, $hasta])->orderBy('fecha')->get(['fecha', 'nombre']) as $feriado) {
            $feriados[(string) $feriado->fecha] = (string) $feriado->nombre;
        }

        return $feriados;
    }
}
