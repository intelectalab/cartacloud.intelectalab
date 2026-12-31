<?php

namespace Pos\Infrastructure\Canales;

use Illuminate\Database\Eloquent\Builder;
use Pos\Infrastructure\Costeo\Calendario;

final class ReporteDeLaFila
{
    private const string ESPERA = 'extract(epoch from resuelto_en - registrado_en) / 60';

    /** @return array<string, mixed> */
    public static function de(int $localId, string $desde, string $hasta): array
    {
        $hora = "extract(hour from registrado_en at time zone '".Calendario::ZONA."')::int";
        $tramo = 'case when personas <= 2 then 0 when personas <= 4 then 1 when personas <= 6 then 2 else 3 end';
        $totales = self::contar(self::delPeriodo($localId, $desde, $hasta), '0')[0] ?? null;

        return [
            'grupos' => $totales['grupos'] ?? 0, 'sentados' => $totales['sentados'] ?? 0, 'se_fueron' => $totales['se_fueron'] ?? 0,
            'personas_que_se_fueron' => $totales['personas_que_se_fueron'] ?? 0,
            'espera_media_min' => $totales['espera_media_min'] ?? null, 'espera_de_quienes_se_fueron_min' => $totales['espera_de_quienes_se_fueron_min'] ?? null,
            'por_hora' => self::contar(self::delPeriodo($localId, $desde, $hasta), $hora),
            'por_tamano' => self::contar(self::delPeriodo($localId, $desde, $hasta), $tramo),
        ];
    }

    /** @return Builder<GrupoEnFila> */
    private static function delPeriodo(int $localId, string $desde, string $hasta): Builder
    {
        $consulta = GrupoEnFila::query()->where('local_id', $localId)->whereNotNull('resuelto_en');
        Calendario::enPeriodo($consulta, 'registrado_en', $localId, $desde, $hasta);

        return $consulta;
    }

    /**
     * @param  Builder<GrupoEnFila>  $consulta
     * @param  literal-string  $grupo
     * @return list<array<string, int|null>>
     */
    private static function contar(Builder $consulta, string $grupo): array
    {
        $espera = self::ESPERA;
        $filas = $consulta->toBase()->selectRaw("$grupo as clave, count(*) as grupos, count(*) filter (where resultado = 'sentado') as sentados,
            count(*) filter (where resultado <> 'sentado') as se_fueron, coalesce(sum(personas) filter (where resultado <> 'sentado'), 0) as personas_que_se_fueron,
            ceil(avg($espera) filter (where resultado = 'sentado')) as espera_media_min, ceil(avg($espera) filter (where resultado <> 'sentado')) as espera_de_quienes_se_fueron_min")
            ->groupByRaw('1')->orderByRaw('1')->get();

        return array_values($filas->map(fn (object $fila): array => array_map(
            fn (mixed $valor): ?int => $valor === null ? null : (int) $valor, (array) $fila,
        ))->all());
    }
}
