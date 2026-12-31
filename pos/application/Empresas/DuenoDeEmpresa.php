<?php

namespace Pos\Application\Empresas;

use Core\Api\Problema;
use Core\Auth\Acceso\Accesos;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Permisos\AsignacionDeRol;
use Pos\Infrastructure\Permisos\Persona;
use Pos\Infrastructure\Permisos\Rol;

final class DuenoDeEmpresa
{
    /** @return array{nombre: string, correo: string|null, ya_entro: bool}|null */
    public static function ver(): ?array
    {
        $persona = self::persona();
        if ($persona === null) {
            return null;
        }
        $correo = Accesos::correoDe($persona->id);

        return ['nombre' => $persona->nombre, 'correo' => $correo, 'ya_entro' => $correo !== null && Accesos::cuentaDe($persona->id)->contrasena_hash !== null];
    }

    public static function enlazar(): string
    {
        $persona = self::persona();
        $dueno = self::ver();
        if ($persona === null || $dueno === null || $dueno['correo'] === null || $dueno['ya_entro']) {
            throw new Problema(ErrorDeEmpresa::DuenoConAcceso, 409, 'Ya tiene acceso', 'El dueño ya creó su contraseña. Si la olvidó, otra persona con permiso en su empresa puede darle un enlace nuevo.');
        }

        return AbrirEmpresa::direccion(Accesos::crearEnlace($persona->id, $dueno['correo']));
    }

    private static function persona(): ?Persona
    {
        $roles = Rol::query()->where('de_fabrica', true)->where('nombre', RolDeFabrica::Dueno->value)->select('id');
        $primera = AsignacionDeRol::query()->whereIn('rol_id', $roles)->whereNull('local_id')->whereNull('retirada_en')->orderBy('id')->value('usuario_id');

        return $primera === null ? null : Persona::query()->where('activo', true)->whereKey($primera)->first();
    }
}
