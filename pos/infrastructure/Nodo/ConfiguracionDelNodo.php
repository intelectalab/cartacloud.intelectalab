<?php

namespace Pos\Infrastructure\Nodo;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Pos\Infrastructure\Permisos\Persona;

final readonly class ConfiguracionDelNodo
{
    public function __construct(private AsignacionesGuardadas $asignaciones) {}

    /** @return array<string, mixed> */
    public function para(int $localId): array
    {
        $delLocal = fn (string $tabla): Builder => self::tabla($tabla)->where('local_id', $localId)->orderBy('id');

        return [
            'local' => (array) self::tabla('local')->where('id', $localId)->first(['id', 'nombre']),
            'zona_horaria' => Calendario::ZONA,
            'origenes' => config()->array('nodo.origenes_del_pos'),
            'comprobante_sin_firma' => config()->string('nodo.comprobante_sin_firma'),
            'areas' => self::filas($delLocal('area_preparacion')->where('activa', true), ['id', 'nombre', 'usa_pantalla']),
            'impresoras' => self::filas($delLocal('impresora')->where('activa', true), [
                'id', 'nombre', 'conexion', DB::raw('host(ip) as ip'), 'puerto', 'nombre_sistema', 'ancho_mm', 'area_preparacion_id', 'uso', 'abre_cajon',
            ]),
            'mesas' => self::filas(self::tabla('mesa')->where('activa', true)->orderBy('id')
                ->whereIn('ambiente_id', self::tabla('ambiente')->select('id')->where('local_id', $localId)->where('activo', true)), ['id', 'numero']),
            'usuarios' => $this->personas($localId),
            'dispositivos' => self::filas($delLocal('dispositivo')->whereNull('revocado_en'), ['id', 'nombre', 'modo', 'token_hash as clave']),
        ];
    }

    /** @return list<array{id: int, nombre: string, capacidades: list<string>}> */
    private function personas(int $localId): array
    {
        $personas = Persona::query()->where('activo', true)->orderBy('id')
            ->whereHas('asignaciones', fn ($asignadas) => $asignadas->where(fn ($lugar) => $lugar->whereNull('local_id')->orWhere('local_id', $localId)))->get();
        $filas = [];
        foreach ($personas as $persona) {
            $capacidades = array_map(fn (Capacidad $capacidad): string => $capacidad->value, $this->asignaciones->permisosDe($persona->id)->capacidadesEn($localId));
            if ($capacidades !== []) {
                $filas[] = ['id' => $persona->id, 'nombre' => $persona->nombre, 'capacidades' => array_values($capacidades)];
            }
        }

        return $filas;
    }

    private static function tabla(string $tabla): Builder
    {
        return DB::table($tabla)->where('tenant_id', Tenancy::actual());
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
