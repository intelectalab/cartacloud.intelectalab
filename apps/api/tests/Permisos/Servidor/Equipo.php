<?php

namespace Tests\Permisos\Servidor;

use Closure;
use Core\Api\Problema;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\EmpresaCreada;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Permisos\AsignacionDeRol;
use Pos\Infrastructure\Permisos\Persona;
use Pos\Infrastructure\Permisos\Rol;

final class Equipo
{
    public static function crearRoles(int $empresaId): void
    {
        event(new EmpresaCreada($empresaId));
    }

    public static function rol(RolDeFabrica $rol): int
    {
        return Rol::query()->where('nombre', $rol->value)->where('de_fabrica', true)->valueOrFail('id');
    }

    public static function persona(string $nombre, ?RolDeFabrica $rol = null, ?int $localId = null): int
    {
        $id = Persona::query()->create(['nombre' => $nombre, 'usuario_pos' => $nombre])->id;
        if ($rol !== null) {
            AsignacionDeRol::query()->create(['usuario_id' => $id, 'local_id' => $localId, 'rol_id' => self::rol($rol)]);
        }

        return $id;
    }

    public static function asignacion(int $personaId): int
    {
        return AsignacionDeRol::query()->where('usuario_id', $personaId)->whereNull('retirada_en')->valueOrFail('id');
    }

    /** @param  Closure(): mixed  $accion */
    public static function como(int $personaId, Closure $accion): string
    {
        PersonaActual::fijar($personaId);
        try {
            $accion();

            return 'hecho';
        } catch (Problema $problema) {
            return (string) $problema->codigo->value;
        } finally {
            PersonaActual::olvidar();
        }
    }
}
