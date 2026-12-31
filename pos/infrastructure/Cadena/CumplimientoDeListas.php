<?php

namespace Pos\Infrastructure\Cadena;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Cadena\DiasDeLista;
use Pos\Domain\Cadena\MomentoDeLista;
use Pos\Infrastructure\Caja\TurnoDeCaja;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Permisos\Local;

final class CumplimientoDeListas
{
    private const int FALTANTES_COMO_MAXIMO = 500;

    /**
     * @param  Builder<Plantilla>  $plantillas
     * @param  list<int>  $locales
     * @return array{datos: list<array<string, mixed>>, faltantes: list<array<string, mixed>>, faltantes_en_total: int}
     */
    public static function de(Builder $plantillas, array $locales, string $desde, string $hasta): array
    {
        $activos = Local::query()->whereKey($locales)->orderBy('nombre')->orderBy('id')->get(['id', 'nombre', 'activo']);
        $trabajados = self::trabajados($locales, $desde, $hasta);
        $firmados = self::firmados($locales, $desde, $hasta);
        $hoy = $activos->mapWithKeys(fn (Local $local): array => [$local->id => Calendario::diaOperativo($local->id)]);
        $datos = $faltantes = [];
        foreach ($plantillas->where('activa', true)->selectRaw("checklist_plantilla.*, (creada_en at time zone '".Calendario::ZONA."')::date::text as creada")->orderBy('nombre')->orderBy('id')->get() as $plantilla) {
            $momento = MomentoDeLista::from($plantilla->momento);
            [$esperadas, $firmadas] = [0, 0];
            foreach ($activos as $local) {
                $suyos = $firmados[$plantilla->id][$local->id] ?? [];
                $esperados = DiasDeLista::esperados($momento, $trabajados[$local->id] ?? [], array_keys($suyos), (string) $plantilla->getAttribute('creada'), (string) $hoy->get($local->id));
                $esperadas += count($esperados ?? []);
                $firmadas += $esperados === null ? array_sum($suyos) : count($suyos);
                foreach ($esperados ?? [] as $dia) {
                    if (! isset($suyos[$dia])) {
                        $faltantes[] = ['dia' => $dia, 'plantilla_id' => $plantilla->id, 'lista' => $plantilla->nombre, 'momento' => $momento->value, 'local_id' => $local->id, 'local' => $local->nombre];
                    }
                }
            }
            $datos[] = [
                'plantilla_id' => $plantilla->id, 'lista' => $plantilla->nombre, 'momento' => $momento->value,
                'esperadas' => $momento->esDiaria() ? $esperadas : null,
                'firmadas' => $firmadas,
                'faltan' => $momento->esDiaria() ? $esperadas - $firmadas : null,
            ];
        }
        usort($faltantes, fn (array $una, array $otra): int => $otra['dia'] <=> $una['dia']);

        return ['datos' => $datos, 'faltantes' => array_slice($faltantes, 0, self::FALTANTES_COMO_MAXIMO), 'faltantes_en_total' => count($faltantes)];
    }

    /**
     * @param  list<int>  $locales
     * @return array<int, list<string>>
     */
    private static function trabajados(array $locales, string $desde, string $hasta): array
    {
        $dias = [];
        foreach (TurnoDeCaja::query()->whereIn('local_id', $locales)->whereBetween('dia_operativo', [$desde, $hasta])->toBase()->distinct()->get(['local_id', DB::raw('dia_operativo::text as dia')]) as $fila) {
            $dias[(int) $fila->local_id][] = (string) $fila->dia;
        }

        return $dias;
    }

    /**
     * @param  list<int>  $locales
     * @return array<int, array<int, array<string, int>>>
     */
    private static function firmados(array $locales, string $desde, string $hasta): array
    {
        $consulta = Ejecucion::query()->whereIn('checklist_ejecucion.local_id', $locales)->whereNotNull('firmado_en');
        Calendario::enPeriodo($consulta, 'iniciado_en', null, $desde, $hasta);
        $firmados = [];
        $filas = $consulta->toBase()->join('local', fn ($union) => $union->on('local.id', '=', 'checklist_ejecucion.local_id')->on('local.tenant_id', '=', 'checklist_ejecucion.tenant_id'))
            ->selectRaw("plantilla_id, local_id, ((iniciado_en at time zone '".Calendario::ZONA."') - local.hora_corte)::date::text as dia, count(*) as cuantas")->groupByRaw('1, 2, 3')->get();
        foreach ($filas as $fila) {
            $firmados[(int) $fila->plantilla_id][(int) $fila->local_id][(string) $fila->dia] = (int) $fila->cuantas;
        }

        return $firmados;
    }
}
