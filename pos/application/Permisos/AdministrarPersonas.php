<?php

namespace Pos\Application\Permisos;

use Core\Audit\Bitacora;
use Core\Auth\Acceso\Accesos;
use Core\Auth\PersonaActual;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Pos\Infrastructure\Permisos\Persona;
use Pos\Infrastructure\Permisos\PinGuardado;
use Pos\Infrastructure\Permisos\RolesGuardados;
use SensitiveParameter;

final readonly class AdministrarPersonas
{
    public function __construct(private RolesGuardados $roles, private AsignacionesGuardadas $asignaciones) {}

    /** @param  array<string, string|null>  $datos */
    public function crear(array $datos): Persona
    {
        return DB::transaction(function () use ($datos): Persona {
            Autoridad::actual($this->asignaciones)->exigir(Capacidad::UsuarioGestionar, null);
            $persona = Persona::query()->create($datos);
            Bitacora::registrar(AccionDePermisos::CrearPersona, 'usuario', $persona->id, ['nombre' => $persona->nombre]);

            return $persona;
        });
    }

    /** @param  array<string, string|bool|null>  $datos */
    public function editar(int $personaId, array $datos): void
    {
        DB::transaction(function () use ($personaId, $datos): void {
            $persona = $this->asignaciones->bloquearPersona($personaId);
            $this->exigirAutoridadSobre($personaId);
            $antes = $persona->ajustes();
            $persona->fill($datos);
            $despues = $persona->ajustes();
            $campos = array_keys(Arr::except($persona->getDirty(), array_keys($despues->comoDatos())));
            if ($despues->comoDatos() !== $antes->comoDatos()) {
                Autoridad::actual($this->asignaciones)->exigirQueSeaOtra($personaId);
                Bitacora::registrar(AccionDePermisos::CambiarSeguridadDePersona, 'usuario', $personaId, ['antes' => $antes->comoDatos(), 'despues' => $despues->comoDatos()]);
            }
            $persona->save();
            if ($campos !== []) {
                Bitacora::registrar(AccionDePermisos::EditarPersona, 'usuario', $personaId, ['campos' => $campos]);
            }
        });
    }

    public function ponerPin(int $personaId, #[SensitiveParameter] string $pin): void
    {
        DB::transaction(function () use ($personaId, $pin): void {
            $persona = $this->asignaciones->bloquearPersona($personaId);
            $this->exigirAutoridadSobre($personaId);
            if (! $persona->activo) {
                throw ErrorDePermisos::PersonaDesactivada->problema();
            }
            $persona->update(PinGuardado::crear($pin));
            Bitacora::registrar(AccionDePermisos::PonerPin, 'usuario', $personaId);
        });
    }

    public function activar(int $personaId): void
    {
        DB::transaction(function () use ($personaId): void {
            $persona = $this->asignaciones->bloquearPersona($personaId);
            $this->exigirAutoridadSobre($personaId);
            if (! $persona->activo) {
                $persona->update(['activo' => true, 'desactivado_en' => null, 'desactivado_por' => null, 'desactivado_motivo' => null]);
                Accesos::reanudar($personaId);
                Bitacora::registrar(AccionDePermisos::ActivarPersona, 'usuario', $personaId);
            }
        });
    }

    public function crearEnlace(int $personaId, string $correo): string
    {
        return DB::transaction(function () use ($personaId, $correo): string {
            $persona = $this->asignaciones->bloquearPersona($personaId);
            $this->exigirAutoridadSobre($personaId);
            Autoridad::actual($this->asignaciones)->exigirQueSeaOtra($personaId);
            if (! $persona->activo) {
                throw ErrorDePermisos::PersonaDesactivada->problema();
            }

            return Accesos::crearEnlace($personaId, $correo);
        });
    }

    private function exigirAutoridadSobre(int $personaId): void
    {
        $quien = Autoridad::actual($this->asignaciones);
        $quien->exigir(Capacidad::UsuarioGestionar, null);
        if ($personaId === PersonaActual::exigir()) {
            return;
        }
        foreach ($this->asignaciones->vigentesDe($personaId) as $asignacion) {
            $rol = $this->roles->bloquear($asignacion->rol_id);
            $quien->exigirQuePuedaEntregar($asignacion->local_id, $this->roles->capacidades($rol->id), $rol->topes());
        }
    }
}
