<?php

namespace Tests\Acceso;

use Core\Auth\Acceso\Accesos;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Testing\TestResponse;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Permisos\Rol;
use Tests\Permisos\Servidor\Equipo;

final class Entrada
{
    public const string CONTRASENA = 'clave-de-prueba-1';

    public static function persona(int $empresaId, string $nombre, RolDeFabrica $rol, ?int $localId = null): int
    {
        return Tenancy::ejecutarComo($empresaId, function () use ($empresaId, $nombre, $rol, $localId): int {
            if (Rol::query()->doesntExist()) {
                Equipo::crearRoles($empresaId);
            }
            $id = Equipo::persona($nombre, $rol, $localId);
            Accesos::crearContrasena(Accesos::crearEnlace($id, self::correo($nombre)), self::CONTRASENA);
            PersonaActual::olvidar();

            return $id;
        });
    }

    public static function correo(string $nombre): string
    {
        return strtolower($nombre).'@ejemplo.com';
    }

    /** @param  array<string, mixed>  $cambios */
    public static function entrar(string $nombre, array $cambios = []): TestResponse
    {
        return test()->postJson('v1/sesion', ['correo' => self::correo($nombre), 'contrasena' => self::CONTRASENA, ...$cambios]);
    }

    public static function token(string $nombre): string
    {
        return self::entrar($nombre)->assertCreated()->json('token');
    }
}
