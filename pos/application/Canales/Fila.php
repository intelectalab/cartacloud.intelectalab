<?php

namespace Pos\Application\Canales;

use Core\Audit\Bitacora;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Canales\TiempoDeEspera;
use Pos\Infrastructure\Canales\GrupoEnFila;
use Pos\Infrastructure\Canales\RotacionDeMesas;
use Pos\Infrastructure\Permisos\Local;

final class Fila
{
    /** @param  array<string, mixed>  $datos */
    public static function unirse(Local $local, array $datos): GrupoEnFila
    {
        return DB::transaction(function () use ($local, $datos): GrupoEnFila {
            Local::query()->lock('for no key update')->findOrFail($local->id);
            $grupo = GrupoEnFila::query()->create([
                'local_id' => $local->id, 'nombre' => $datos['nombre'], 'telefono' => $datos['telefono'] ?? null, 'personas' => $datos['personas'],
                'estimado_min' => self::estimar($local->id, $datos['personas'], self::esperando($local->id)), 'seguimiento' => DireccionPublica::seguimiento(),
            ]);
            Bitacora::registrar(AccionDeCanales::UnirseALaFila, 'fila_virtual', $grupo->id, ['personas' => $grupo->personas], $local->id);

            return $grupo->refresh();
        });
    }

    public static function avisar(string $grupoId): GrupoEnFila
    {
        return self::cambiar($grupoId, AccionDeCanales::AvisarEnLaFila, ['avisado_en' => DB::raw('coalesce(avisado_en, now())')], []);
    }

    public static function resolver(string $grupoId, string $resultado): GrupoEnFila
    {
        return self::cambiar($grupoId, AccionDeCanales::ResolverLaFila, ['resuelto_en' => DB::raw('now()'), 'resultado' => $resultado], ['resultado' => $resultado]);
    }

    /** @return array{posicion: int, estimado_min: int|null} */
    public static function lugarDe(GrupoEnFila $grupo): array
    {
        $delante = self::esperando($grupo->local_id)->where(fn ($antes) => $antes->where('registrado_en', '<', $grupo->getRawOriginal('registrado_en'))
            ->orWhere(fn ($empate) => $empate->where('registrado_en', $grupo->getRawOriginal('registrado_en'))->where('id', '<', $grupo->id)));

        return ['posicion' => $delante->clone()->count() + 1, 'estimado_min' => self::estimar($grupo->local_id, $grupo->personas, $delante)];
    }

    /** @return array{esperando: int, estimado_min: int|null} */
    public static function resumen(int $localId, int $personas): array
    {
        return ['esperando' => self::esperando($localId)->count(), 'estimado_min' => self::estimar($localId, $personas, self::esperando($localId))];
    }

    /** @return Builder<GrupoEnFila> */
    public static function esperando(int $localId): Builder
    {
        return GrupoEnFila::query()->where('local_id', $localId)->whereNull('resuelto_en');
    }

    /** @param  Builder<GrupoEnFila>  $delante */
    private static function estimar(int $localId, int $personas, Builder $delante): ?int
    {
        return TiempoDeEspera::estimar(
            $personas,
            array_values($delante->pluck('personas')->map(fn (mixed $una): int => (int) $una)->all()),
            RotacionDeMesas::mesasPorTramo($localId),
            RotacionDeMesas::minutosPorTramo($localId),
        );
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @param  array<string, mixed>  $detalle
     */
    private static function cambiar(string $grupoId, AccionDeCanales $accion, array $cambios, array $detalle): GrupoEnFila
    {
        return DB::transaction(function () use ($grupoId, $accion, $cambios, $detalle): GrupoEnFila {
            $grupo = GrupoEnFila::query()->lockForUpdate()->findOrFail($grupoId);
            if ($grupo->resuelto_en !== null) {
                throw ErrorDeCanales::FilaResuelta->problema();
            }
            GrupoEnFila::query()->whereKey($grupo->id)->toBase()->update($cambios);
            Bitacora::registrar($accion, 'fila_virtual', $grupo->id, $detalle, $grupo->local_id);

            return $grupo->refresh();
        });
    }
}
