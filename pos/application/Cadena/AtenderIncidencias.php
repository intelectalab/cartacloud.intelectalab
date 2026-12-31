<?php

namespace Pos\Application\Cadena;

use Closure;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Core\Auth\PersonaActual;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Cadena\Ejecucion;
use Pos\Infrastructure\Cadena\Incidencia;

final class AtenderIncidencias
{
    public static function reportar(int $localId, string $descripcion, ?string $ejecucionId, ?int $itemId): Incidencia
    {
        return DB::transaction(function () use ($localId, $descripcion, $ejecucionId, $itemId): Incidencia {
            $ejecucion = $ejecucionId === null ? null : Ejecucion::query()->where('local_id', $localId)->whereKey($ejecucionId)->first();
            $faltaLaLista = $ejecucion === null && ($ejecucionId !== null || $itemId !== null);
            if ($faltaLaLista || ($itemId !== null && ! in_array($itemId, $ejecucion->items ?? [], true))) {
                throw Problema::de(CodigoDeError::RelacionInvalida);
            }
            $incidencia = Incidencia::query()->create([
                'local_id' => $localId, 'descripcion' => trim($descripcion), 'ejecucion_id' => $ejecucionId, 'item_id' => $itemId, 'reportado_por' => PersonaActual::exigir(),
            ]);
            Bitacora::registrar(AccionDeCadena::ReportarIncidencia, 'incidencia', $incidencia->id, ['descripcion' => $incidencia->descripcion], $localId);

            return $incidencia->refresh();
        });
    }

    public static function atender(int $id): void
    {
        self::abierta($id, function (Incidencia $incidencia): void {
            if ($incidencia->estado === 'abierta') {
                $incidencia->update(['estado' => 'en_curso', 'atendida_por' => PersonaActual::exigir()]);
                Bitacora::registrar(AccionDeCadena::AtenderIncidencia, 'incidencia', $incidencia->id, localId: $incidencia->local_id);
            }
        });
    }

    public static function resolver(int $id, string $solucion): void
    {
        self::abierta($id, function (Incidencia $incidencia) use ($solucion): void {
            Incidencia::query()->whereKey($incidencia->id)->update([
                'estado' => 'resuelta', 'atendida_por' => PersonaActual::exigir(), 'resuelta_en' => DB::raw('now()'), 'solucion' => trim($solucion),
            ]);
            Bitacora::registrar(AccionDeCadena::ResolverIncidencia, 'incidencia', $incidencia->id, ['solucion' => trim($solucion)], $incidencia->local_id);
        });
    }

    /** @param  Closure(Incidencia): void  $accion */
    private static function abierta(int $id, Closure $accion): void
    {
        DB::transaction(function () use ($id, $accion): void {
            $incidencia = Incidencia::query()->lockForUpdate()->findOrFail($id);
            if ($incidencia->estado === 'resuelta') {
                throw ErrorDeCadena::IncidenciaResuelta->problema();
            }
            $accion($incidencia);
        });
    }
}
