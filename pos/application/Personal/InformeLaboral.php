<?php

namespace Pos\Application\Personal;

use Pos\Domain\Personal\ComparacionDeHoras;
use Pos\Domain\Personal\CostoLaboral;
use Pos\Domain\Personal\HorasDePersona;
use Pos\Domain\Personal\TiempoConCosto;
use Pos\Domain\Personal\TurnoProgramado;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Permisos\Persona;
use Pos\Infrastructure\Personal\MarcasDelPeriodo;
use Pos\Infrastructure\Personal\PersonalDelLocal;
use Pos\Infrastructure\Personal\TurnoPersonal;
use Pos\Infrastructure\Reportes\Periodo;
use Pos\Infrastructure\Reportes\VentasDelPeriodo;

final class InformeLaboral
{
    /** @return array<string, mixed> */
    public static function calcular(?int $localId, string $desde, string $hasta): array
    {
        $locales = Local::query()->when($localId !== null, fn ($suyos) => $suyos->whereKey($localId))->orderBy('nombre')->get();
        $programado = [];
        $real = [];
        $filas = [];
        foreach ($locales as $local) {
            $turnos = array_values(TurnoPersonal::query()->where('local_id', $local->id)->whereNull('anulado_en')
                ->whereBetween('fecha', [$desde, $hasta])->orderBy('id')->get()
                ->map(fn (TurnoPersonal $turno): TurnoProgramado => $turno->programado())->all());
            $marcas = MarcasDelPeriodo::de($local, $desde, $hasta);
            $costos = PersonalDelLocal::costos(array_column($marcas->horas, 'personaId'));
            $porPersona = array_column($marcas->horas, null, 'personaId');
            foreach (ComparacionDeHoras::calcular($turnos, $marcas->horas) as $comparada) {
                $id = $comparada->personaId;
                $suyos = array_values(array_filter($turnos, fn (TurnoProgramado $turno): bool => $turno->personaId === $id));
                $horas = $porPersona[$id] ?? new HorasDePersona($id, [], []);
                $trabajados = [];
                foreach ($horas->tramos as $tramo) {
                    $trabajados[] = new TiempoConCosto($tramo->segundos, PersonalDelLocal::costoEn($costos[$id] ?? [], $tramo->entrada->ocurridoEn) ?? 0);
                }
                array_push($programado, ...$suyos);
                array_push($real, ...$trabajados);
                $filas[] = [
                    'usuario_id' => $id,
                    'local_id' => $local->id,
                    'local' => $local->nombre,
                    'programado_seg' => $comparada->programadosSeg,
                    'trabajado_seg' => $comparada->trabajadosSeg,
                    'diferencia_seg' => $comparada->diferenciaSeg,
                    'costo_programado_cent' => CostoLaboral::calcular($suyos, 0, null)->costoCent,
                    'costo_real_cent' => CostoLaboral::calcular($trabajados, 0, null)->costoCent,
                    'marcas_sin_pareja' => count($horas->sinPareja),
                    'sin_costo' => $trabajados !== [] && ! isset($costos[$id]),
                ];
            }
        }
        $venta = VentasDelPeriodo::de(new Periodo($localId, $desde, $hasta))->total()->ventaNetaCent;
        $base = max($venta, 0);
        $meta = $localId === null ? null : $locales->first()?->getAttribute('meta_laboral_bp');
        $meta = is_int($meta) ? $meta : null;

        return [
            'venta_neta_cent' => $venta,
            'meta_laboral_bp' => $meta,
            'programado' => self::resumir(CostoLaboral::calcular($programado, $base, $meta)),
            'real' => self::resumir(CostoLaboral::calcular($real, $base, $meta)),
            'personas' => self::conNombres($filas),
        ];
    }

    /** @return array<string, int|bool|null> */
    private static function resumir(CostoLaboral $costo): array
    {
        return [
            'segundos' => $costo->segundos,
            'costo_cent' => $costo->costoCent,
            'porcentaje_bp' => $costo->porcentajeBp,
            'exceso_cent' => $costo->excesoCent,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return list<array<string, mixed>>
     */
    private static function conNombres(array $filas): array
    {
        $personas = Persona::query()->findMany(array_column($filas, 'usuario_id'))->keyBy('id');
        $filas = array_map(fn (array $fila): array => [
            'nombre' => $personas->get($fila['usuario_id'])?->nombre, 'puesto' => $personas->get($fila['usuario_id'])?->puesto, ...$fila,
        ], $filas);
        usort($filas, fn (array $a, array $b): int => [$a['nombre'], $a['usuario_id'], $a['local']] <=> [$b['nombre'], $b['usuario_id'], $b['local']]);

        return $filas;
    }
}
