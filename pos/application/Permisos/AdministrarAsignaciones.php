<?php

namespace Pos\Application\Permisos;

use Core\Audit\Bitacora;
use Core\Auth\Acceso\Accesos;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Permisos\AsignacionDeRol;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Pos\Infrastructure\Permisos\Rol;
use Pos\Infrastructure\Permisos\RolesGuardados;

final readonly class AdministrarAsignaciones
{
    public function __construct(private RolesGuardados $roles, private AsignacionesGuardadas $asignaciones) {}

    public function asignar(int $personaId, ?int $localId, int $rolId): AsignacionDeRol
    {
        return DB::transaction(function () use ($personaId, $localId, $rolId): AsignacionDeRol {
            $rol = $this->roles->bloquear($rolId);
            $persona = $this->asignaciones->bloquearPersona($personaId);
            $quien = $this->autoridadSobre($personaId, $localId);
            if ($rol->archivado_en !== null) {
                throw ErrorDePermisos::RolArchivado->problema();
            }
            if (! $persona->activo) {
                throw ErrorDePermisos::PersonaDesactivada->problema();
            }
            $quien->exigirQuePuedaEntregar($localId, $this->roles->capacidades($rolId), $rol->topes());

            if ($this->asignaciones->vigentesDe($personaId)->contains(fn (AsignacionDeRol $vigente): bool => $vigente->local_id === $localId)) {
                throw ErrorDePermisos::YaTieneRol->problema();
            }

            $asignacion = $this->asignaciones->crear($personaId, $localId, $rolId, $quien->personaId);
            Bitacora::registrar(AccionDePermisos::AsignarRol, 'usuario', $personaId, ['rol_id' => $rolId], $localId);

            return $asignacion;
        });
    }

    public function retirar(int $asignacionId, string $motivo): void
    {
        DB::transaction(function () use ($asignacionId, $motivo): void {
            $dueno = $this->roles->bloquearDueno();
            $asignacion = $this->asignaciones->bloquear($asignacionId);
            $quien = $this->autoridadSobre($asignacion->usuario_id, $asignacion->local_id);
            $this->exigirQuePuedaQuitar($quien, $asignacion, $dueno);
            $motivo = Autoridad::motivo($motivo);
            $this->asignaciones->retirar($asignacionId, $quien->personaId, $motivo);
            Bitacora::registrar(
                AccionDePermisos::RetirarRol, 'usuario', $asignacion->usuario_id,
                ['rol_id' => $asignacion->rol_id, 'motivo' => $motivo], $asignacion->local_id,
            );
        });
    }

    public function desactivar(int $personaId, string $motivo): void
    {
        DB::transaction(function () use ($personaId, $motivo): void {
            $dueno = $this->roles->bloquearDueno();
            $this->asignaciones->bloquearPersona($personaId);
            $quien = $this->autoridadSobre($personaId, null);
            foreach ($this->asignaciones->vigentesDe($personaId) as $asignacion) {
                $this->exigirQuePuedaQuitar($quien, $asignacion, $dueno);
            }
            $motivo = Autoridad::motivo($motivo);
            $this->asignaciones->desactivar($personaId, $quien->personaId, $motivo);
            Accesos::suspender($personaId);
            Bitacora::registrar(AccionDePermisos::DesactivarPersona, 'usuario', $personaId, ['motivo' => $motivo]);
        });
    }

    private function autoridadSobre(int $personaId, ?int $localId): Autoridad
    {
        $quien = Autoridad::actual($this->asignaciones);
        $quien->exigir(Capacidad::UsuarioGestionar, $localId);
        $quien->exigirQueSeaOtra($personaId);

        return $quien;
    }

    private function exigirQuePuedaQuitar(Autoridad $quien, AsignacionDeRol $asignacion, Rol $dueno): void
    {
        $rol = $asignacion->rol_id === $dueno->id ? $dueno : $this->roles->bloquear($asignacion->rol_id);
        $quien->exigirQuePuedaEntregar($asignacion->local_id, $this->roles->capacidades($rol->id), $rol->topes());
        if ($rol->id === $dueno->id && $asignacion->local_id === null
            && ! $this->asignaciones->hayOtroActivoEnLaEmpresa($dueno->id, $asignacion->usuario_id)) {
            throw ErrorDePermisos::UltimoDueno->problema();
        }
    }
}
