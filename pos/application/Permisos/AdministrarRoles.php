<?php

namespace Pos\Application\Permisos;

use Closure;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\AjustesDeSeguridad;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Permisos\Topes;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Pos\Infrastructure\Permisos\Rol;
use Pos\Infrastructure\Permisos\RolesGuardados;

final readonly class AdministrarRoles
{
    public function __construct(private RolesGuardados $roles, private AsignacionesGuardadas $asignaciones) {}

    public function copiar(int $rolId, string $nombre): Rol
    {
        return DB::transaction(function () use ($rolId, $nombre): Rol {
            [$rol, $quien] = $this->abrir($rolId);

            $copia = $this->roles->crear(self::nombre($nombre), $this->roles->capacidades($rolId), $rol->topes(), $quien->personaId);
            $copia->update($rol->ajustes()->comoDatos());
            self::anotar(AccionDePermisos::CrearRol, $copia, ['nombre' => $copia->nombre, 'copiado_de' => $rolId]);

            return $copia;
        });
    }

    public function renombrar(int $rolId, string $nombre): void
    {
        $this->cambiarPropio($rolId, function (Rol $rol) use ($nombre): void {
            $antes = $rol->nombre;
            $rol->update(['nombre' => self::nombre($nombre)]);
            self::anotar(AccionDePermisos::RenombrarRol, $rol, ['antes' => $antes, 'despues' => $rol->nombre]);
        });
    }

    public function darCapacidad(int $rolId, Capacidad $capacidad): void
    {
        $this->cambiarPropio($rolId, function (Rol $rol, Autoridad $quien) use ($capacidad): void {
            $quien->exigirQuePuedaEntregar(null, [$capacidad], new Topes);
            $this->roles->dar($rol->id, $capacidad, $quien->personaId);
            self::anotar(AccionDePermisos::DarPermiso, $rol, ['permiso' => $capacidad->value]);
        });
    }

    public function retirarCapacidad(int $rolId, Capacidad $capacidad, string $motivo): void
    {
        $this->cambiarPropio($rolId, function (Rol $rol, Autoridad $quien) use ($capacidad, $motivo): void {
            $motivo = Autoridad::motivo($motivo);
            if (! $this->roles->retirar($rol->id, $capacidad, $quien->personaId, $motivo)) {
                throw Problema::de(CodigoDeError::NoEncontrado);
            }
            self::anotar(AccionDePermisos::RetirarPermiso, $rol, ['permiso' => $capacidad->value, 'motivo' => $motivo]);
        });
    }

    public function cambiarTopes(int $rolId, Topes $topes): void
    {
        DB::transaction(function () use ($rolId, $topes): void {
            [$rol, $quien] = $this->abrir($rolId);
            $quien->exigirQueNoSeaSuRol($rolId);
            $quien->exigirQuePuedaEntregar(null, [], $topes);
            $antes = $rol->topes();
            $rol->update(Rol::columnasDeTopes($topes));
            self::anotar(AccionDePermisos::CambiarTopes, $rol, ['antes' => $antes->comoDatos(), 'despues' => $topes->comoDatos()]);
        });
    }

    public function cambiarSeguridad(int $rolId, AjustesDeSeguridad $ajustes): void
    {
        DB::transaction(function () use ($rolId, $ajustes): void {
            [$rol, $quien] = $this->abrir($rolId);
            $quien->exigirQueNoSeaSuRol($rolId);
            $antes = $rol->ajustes();
            $rol->update($ajustes->comoDatos());
            self::anotar(AccionDePermisos::CambiarSeguridadDeRol, $rol, ['antes' => $antes->comoDatos(), 'despues' => $ajustes->comoDatos()]);
        });
    }

    public function archivar(int $rolId, string $motivo): void
    {
        $this->cambiarPropio($rolId, function (Rol $rol, Autoridad $quien) use ($motivo): void {
            if ($this->roles->estaAsignado($rol->id)) {
                throw ErrorDePermisos::RolEnUso->problema();
            }
            $motivo = Autoridad::motivo($motivo);
            $this->roles->archivar($rol->id, $quien->personaId, $motivo);
            self::anotar(AccionDePermisos::ArchivarRol, $rol, ['motivo' => $motivo]);
        });
    }

    /** @param  Closure(Rol, Autoridad): mixed  $cambio */
    private function cambiarPropio(int $rolId, Closure $cambio): void
    {
        DB::transaction(function () use ($rolId, $cambio): void {
            [$rol, $quien] = $this->abrir($rolId);
            if ($rol->de_fabrica) {
                throw ErrorDePermisos::RolDeFabrica->problema();
            }
            $quien->exigirQueNoSeaSuRol($rolId);
            $cambio($rol, $quien);
        });
    }

    /** @return array{Rol, Autoridad} */
    private function abrir(int $rolId): array
    {
        $rol = $this->roles->bloquear($rolId);
        $quien = Autoridad::actual($this->asignaciones);
        $quien->exigir(Capacidad::RolGestionar, null);
        if ($rol->archivado_en !== null) {
            throw ErrorDePermisos::RolArchivado->problema();
        }
        $quien->exigirQuePuedaEntregar(null, $this->roles->capacidades($rolId), $rol->topes());

        return [$rol, $quien];
    }

    /** @param  array<string, mixed>  $detalle */
    private static function anotar(AccionDePermisos $accion, Rol $rol, array $detalle): void
    {
        Bitacora::registrar($accion, 'rol', $rol->id, $detalle);
    }

    private static function nombre(string $nombre): string
    {
        $nombre = trim($nombre);

        return $nombre !== '' ? $nombre : throw Problema::de(CodigoDeError::DatosInvalidos, ['nombre' => 'Escribe el nombre del rol.']);
    }
}
