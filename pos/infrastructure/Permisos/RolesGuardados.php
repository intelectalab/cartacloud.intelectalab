<?php

namespace Pos\Infrastructure\Permisos;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Domain\Permisos\Topes;

final class RolesGuardados
{
    /** @param  list<Capacidad>  $capacidades */
    public function crear(string $nombre, array $capacidades, Topes $topes, ?int $por, bool $deFabrica = false): Rol
    {
        $rol = Rol::query()->create(['nombre' => trim($nombre), 'de_fabrica' => $deFabrica, ...Rol::columnasDeTopes($topes)]);
        CapacidadDeRol::query()->insert(array_map(fn (Capacidad $capacidad): array => [
            'tenant_id' => Tenancy::actual(), 'rol_id' => $rol->id, 'capacidad' => $capacidad->value, 'otorgada_por' => $por,
        ], $capacidades));

        return $rol;
    }

    public function bloquear(int $id): Rol
    {
        return Rol::query()->lockForUpdate()->findOrFail($id);
    }

    public function bloquearDueno(): Rol
    {
        return Rol::query()->where('de_fabrica', true)->where('nombre', RolDeFabrica::Dueno->value)->lockForUpdate()->firstOrFail();
    }

    /** @return list<Capacidad> */
    public function capacidades(int $rolId): array
    {
        return array_values(CapacidadDeRol::query()->where('rol_id', $rolId)->whereNull('retirada_en')->orderBy('id')->get()
            ->map(fn (CapacidadDeRol $fila): Capacidad => Capacidad::from($fila->capacidad))->all());
    }

    public function dar(int $rolId, Capacidad $capacidad, int $por): void
    {
        CapacidadDeRol::query()->create(['rol_id' => $rolId, 'capacidad' => $capacidad->value, 'otorgada_por' => $por]);
    }

    public function retirar(int $rolId, Capacidad $capacidad, int $por, string $motivo): bool
    {
        return CapacidadDeRol::query()->where('rol_id', $rolId)->where('capacidad', $capacidad->value)->whereNull('retirada_en')
            ->update(['retirada_en' => DB::raw('now()'), 'retirada_por' => $por, 'retirada_motivo' => $motivo]) === 1;
    }

    public function archivar(int $rolId, int $por, string $motivo): void
    {
        Rol::query()->whereKey($rolId)
            ->update(['archivado_en' => DB::raw('now()'), 'archivado_por' => $por, 'archivado_motivo' => $motivo]);
    }

    public function estaAsignado(int $rolId): bool
    {
        return AsignacionDeRol::query()->where('rol_id', $rolId)->whereNull('retirada_en')->exists();
    }
}
