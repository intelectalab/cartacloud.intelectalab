<?php

namespace Pos\Infrastructure\Comercial;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class DatosComerciales
{
    /** @return array<string, list<array<string, mixed>>> */
    public static function para(int $localId): array
    {
        $promociones = Promocion::query()->where('activa', true)->whereRaw('(hasta is null or hasta > now())')
            ->whereRaw('(locales is null or ? = any(locales))', [$localId])->orderBy('id')->get();
        $usos = UsosDePromociones::porPromocion(array_values($promociones->pluck('id')->all()));
        $componentes = self::tabla('combo_componente')->whereNull('retirado_en')
            ->whereIn('combo_id', self::tabla('producto')->select('id')->where('activo', true)->where('tipo', 'combo'));

        return [
            'combo_componente' => self::filas($componentes->clone()->orderBy('combo_id')->orderBy('orden')->orderBy('id'), ['id', 'combo_id', 'producto_id', 'cantidad_mil', 'orden']),
            'combo_sustituto' => self::filas(self::tabla('combo_sustituto')->whereNull('retirado_en')->whereIn('componente_id', $componentes->clone()->select('id'))
                ->whereIn('producto_id', self::tabla('producto')->select('id')->where('activo', true))->orderBy('componente_id')->orderBy('producto_id'), ['componente_id', 'producto_id', 'recargo_cent']),
            'promocion' => array_values($promociones->map(fn (Promocion $promocion): array => [
                ...$promocion->only(['id', 'nombre', 'tipo', 'regla', 'requiere_cupon', 'usos_por_cliente']),
                'desde' => self::instante($promocion->desde),
                'hasta' => $promocion->hasta === null ? null : self::instante($promocion->hasta),
                'disponibles' => self::disponibles($promocion->usos_maximos, $usos[$promocion->id] ?? 0),
            ])->all()),
            'cupon' => array_values(Cupon::query()->where('activo', true)->whereIn('promocion_id', $promociones->where('requiere_cupon', true)->pluck('id'))->orderBy('id')->get()
                ->map(fn (Cupon $cupon): array => [...$cupon->only(['id', 'promocion_id', 'codigo']), 'disponibles' => self::disponibles($cupon->usos_maximos, $cupon->usos)])->all()),
            'programa_puntos' => self::filas(self::tabla('programa_puntos')->where('activo', true), ['cent_por_punto', 'valor_punto_cent', 'canje']),
            'sugerencia' => self::sugerencias($localId),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function sugerencias(int $localId): array
    {
        $activos = self::tabla('producto')->select('id')->where('activo', true);
        $reglas = self::filas(self::tabla('regla_maridaje')->where('activa', true)->whereIn('producto_id', $activos)->whereIn('sugerir_producto_id', $activos)
            ->orderBy('producto_id')->orderByDesc('prioridad')->orderBy('id'), ['producto_id', 'sugerir_producto_id', DB::raw("'regla' as fuente"), 'texto']);
        $propias = array_map(fn (array $regla): string => $regla['producto_id'].':'.$regla['sugerir_producto_id'], $reglas);
        $historial = array_filter(
            self::filas(self::tabla('sugerencia_cruzada')->where('local_id', $localId)->where('fuente', 'historial')->where('vigente', true)
                ->whereIn('producto_id', $activos)->whereIn('sugerir_producto_id', $activos)->orderBy('producto_id')->orderByDesc('puntaje_bp')->orderBy('sugerir_producto_id'),
                ['producto_id', 'sugerir_producto_id', 'fuente', DB::raw('null::text as texto')]),
            fn (array $fila): bool => ! in_array($fila['producto_id'].':'.$fila['sugerir_producto_id'], $propias, true),
        );
        $orden = [];

        return array_map(function (array $fila) use (&$orden): array {
            $orden[$fila['producto_id']] = ($orden[$fila['producto_id']] ?? 0) + 1;

            return [...$fila, 'orden' => $orden[$fila['producto_id']]];
        }, [...$reglas, ...$historial]);
    }

    private static function disponibles(?int $maximos, int $usos): ?int
    {
        return $maximos === null ? null : max(0, $maximos - $usos);
    }

    private static function instante(CarbonImmutable $instante): string
    {
        return $instante->utc()->toIso8601ZuluString('millisecond');
    }

    private static function tabla(string $tabla): Builder
    {
        return DB::table($tabla)->where("$tabla.tenant_id", Tenancy::actual());
    }

    /**
     * @param  list<mixed>  $columnas
     * @return list<array<string, mixed>>
     */
    private static function filas(Builder $consulta, array $columnas): array
    {
        return array_values($consulta->get($columnas)->map(fn (object $fila): array => (array) $fila)->all());
    }
}
