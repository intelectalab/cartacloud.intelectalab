<?php

namespace Pos\Api\Cadena;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\PersonaActual;
use Illuminate\Http\Request;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Permisos\PermisosDePersona;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Pos\Infrastructure\Permisos\Local;

final readonly class Alcance
{
    public function __construct(private AsignacionesGuardadas $asignaciones) {}

    /** @return list<int> */
    public function locales(Request $peticion, Capacidad ...$capacidades): array
    {
        $peticion->validate(['local_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/']]);
        $permisos = $this->permisos();
        $visibles = array_values(array_filter(
            Local::query()->orderBy('id')->pluck('id')->all(),
            fn (int $localId): bool => self::puede($permisos, $localId, $capacidades),
        ));
        if (! $peticion->filled('local_id')) {
            return $visibles;
        }
        $pedido = $peticion->integer('local_id');

        return in_array($pedido, $visibles, true) ? [$pedido] : throw Problema::de(CodigoDeError::SinCapacidad);
    }

    public function exigir(int $localId, Capacidad ...$capacidades): void
    {
        if (! self::puede($this->permisos(), $localId, $capacidades)) {
            throw Problema::de(CodigoDeError::SinCapacidad);
        }
    }

    public function tiene(Capacidad $capacidad, ?int $localId): bool
    {
        return $this->permisos()->tiene($capacidad, $localId);
    }

    private function permisos(): PermisosDePersona
    {
        return $this->asignaciones->permisosDe(PersonaActual::exigir());
    }

    /** @param  array<Capacidad>  $capacidades */
    private static function puede(PermisosDePersona $permisos, int $localId, array $capacidades): bool
    {
        return array_any($capacidades, fn (Capacidad $capacidad): bool => $permisos->tiene($capacidad, $localId));
    }
}
