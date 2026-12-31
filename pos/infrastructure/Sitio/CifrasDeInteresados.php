<?php

namespace Pos\Infrastructure\Sitio;

use Illuminate\Support\Facades\DB;
use stdClass;

final class CifrasDeInteresados
{
    private const int ENTERO_BP = 10000;

    private const string CONTEO = <<<'SQL'
        count(*) as total,
        count(*) filter (where estado = 'nuevo') as sin_contactar,
        count(*) filter (where estado = 'demo') as con_demo,
        count(*) filter (where estado = 'cliente') as clientes,
        count(*) filter (where estado = 'perdido') as perdidos
        SQL;

    /** @return array<string, int|null> */
    public static function ver(): array
    {
        /** @var stdClass $fila */
        $fila = DB::table('prospecto')->selectRaw(self::CONTEO.', count(*) filter (where '.FiltroDeInteresados::POR_CONTACTAR.') as por_contactar')->first();
        $cerrados = $fila->clientes + $fila->perdidos;

        return [
            'total' => $fila->total,
            'sin_contactar' => $fila->sin_contactar,
            'por_contactar' => $fila->por_contactar,
            'con_demo' => $fila->con_demo,
            'cierre_bp' => $cerrados === 0 ? null : intdiv($fila->clientes * self::ENTERO_BP + intdiv($cerrados, 2), $cerrados),
        ];
    }

    /** @return list<array{valor: string, cuantos: int}> */
    public static function cuantosPor(string $columna): array
    {
        return array_values(DB::table('prospecto')->whereNotNull($columna)->groupBy($columna)->orderByDesc('cuantos')->orderBy($columna)
            ->get([$columna.' as valor', DB::raw('count(*) as cuantos')])
            ->map(fn (stdClass $fila): array => ['valor' => $fila->valor, 'cuantos' => $fila->cuantos])->all());
    }
}
