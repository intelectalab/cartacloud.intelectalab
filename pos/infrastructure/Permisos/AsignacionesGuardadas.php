<?php

namespace Pos\Infrastructure\Permisos;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;
use Pos\Domain\Permisos\AjustesDeSeguridad;
use Pos\Domain\Permisos\Asignacion;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Permisos\PermisosDePersona;

final class AsignacionesGuardadas
{
    public function permisosDe(int $personaId): PermisosDePersona
    {
        $filas = AsignacionDeRol::query()
            ->join('usuario', fn ($union) => $union->on('usuario.tenant_id', 'usuario_local.tenant_id')->on('usuario.id', 'usuario_local.usuario_id'))
            ->where('usuario_id', $personaId)->where('usuario.activo', true)->whereNull('retirada_en')
            ->orderBy('usuario_local.id')
            ->get(['usuario_local.*', 'usuario.pide_pin', 'usuario.autoriza_lo_propio']);
        $roles = Rol::query()->findMany($filas->pluck('rol_id'))->keyBy('id');
        $capacidades = CapacidadDeRol::query()->whereIn('rol_id', $roles->keys())->whereNull('retirada_en')->orderBy('id')->get()->groupBy('rol_id');

        $ajustes = $filas->first();
        $rolDe = fn (AsignacionDeRol $fila): Rol => $roles->get($fila->rol_id) ?? throw new LogicException("La asignación $fila->id no tiene rol.");

        return new PermisosDePersona(array_values($filas->map(fn (AsignacionDeRol $fila): Asignacion => new Asignacion(
            $fila->rol_id,
            $fila->local_id,
            array_values($capacidades->get($fila->rol_id, new Collection)
                ->map(fn (CapacidadDeRol $dada): Capacidad => Capacidad::from($dada->capacidad))->all()),
            $rolDe($fila)->topes(),
            $rolDe($fila)->pide_pin,
            $rolDe($fila)->autoriza_lo_propio,
        ))->all()), new AjustesDeSeguridad($ajustes?->pide_pin, $ajustes?->autoriza_lo_propio));
    }

    public function crear(int $personaId, ?int $localId, int $rolId, int $por): AsignacionDeRol
    {
        return AsignacionDeRol::query()->create([
            'usuario_id' => $personaId, 'local_id' => $localId, 'rol_id' => $rolId, 'otorgada_por' => $por,
        ]);
    }

    public function bloquear(int $id): AsignacionDeRol
    {
        return AsignacionDeRol::query()->whereNull('retirada_en')->lockForUpdate()->findOrFail($id);
    }

    /** @return Collection<int, AsignacionDeRol> */
    public function vigentesDe(int $personaId): Collection
    {
        return AsignacionDeRol::query()->where('usuario_id', $personaId)->whereNull('retirada_en')->orderBy('id')->get();
    }

    public function retirar(int $id, int $por, string $motivo): void
    {
        AsignacionDeRol::query()->whereKey($id)
            ->update(['retirada_en' => DB::raw('now()'), 'retirada_por' => $por, 'retirada_motivo' => $motivo]);
    }

    public function hayOtroActivoEnLaEmpresa(int $rolId, int $personaId): bool
    {
        return AsignacionDeRol::query()->where('rol_id', $rolId)->whereNull('local_id')->whereNull('retirada_en')
            ->whereIn('usuario_id', Persona::query()->select('id')->where('activo', true)->whereKeyNot($personaId))->exists();
    }

    public function bloquearPersona(int $id): Persona
    {
        return Persona::query()->lockForUpdate()->findOrFail($id);
    }

    public function desactivar(int $personaId, int $por, string $motivo): void
    {
        Persona::query()->whereKey($personaId)->update([
            'activo' => false, 'desactivado_en' => DB::raw('now()'), 'desactivado_por' => $por, 'desactivado_motivo' => $motivo,
        ]);
    }
}
