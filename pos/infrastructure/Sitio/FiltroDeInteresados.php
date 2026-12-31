<?php

namespace Pos\Infrastructure\Sitio;

use Illuminate\Database\Eloquent\Builder;

final class FiltroDeInteresados
{
    public const string POR_CONTACTAR = "estado not in ('cliente', 'perdido') and proximo_contacto <= (now() at time zone 'America/Lima')::date";

    private const array IGUALES = ['estado' => 'estado', 'origen' => 'origen', 'plan' => 'plan_interes', 'locales' => 'locales'];

    private const array FECHAS = [
        'desde' => "(creado_en at time zone 'America/Lima')::date >= ?::date",
        'hasta' => "(creado_en at time zone 'America/Lima')::date <= ?::date",
        'contacto_desde' => 'proximo_contacto >= ?::date',
        'contacto_hasta' => 'proximo_contacto <= ?::date',
    ];

    /**
     * @param  array<string, string>  $filtros
     * @return Builder<Prospecto>
     */
    public static function consulta(array $filtros): Builder
    {
        $consulta = Prospecto::query();
        foreach (self::IGUALES as $filtro => $columna) {
            if (isset($filtros[$filtro])) {
                $consulta->where($columna, $filtros[$filtro]);
            }
        }
        foreach (self::FECHAS as $filtro => $condicion) {
            if (isset($filtros[$filtro])) {
                $consulta->whereRaw($condicion, [$filtros[$filtro]]);
            }
        }
        if (($filtros['por_contactar'] ?? null) === 'si') {
            $consulta->whereRaw(self::POR_CONTACTAR);
        }

        return $consulta;
    }
}
