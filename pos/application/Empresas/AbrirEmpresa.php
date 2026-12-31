<?php

namespace Pos\Application\Empresas;

use Core\Auth\Acceso\Accesos;
use Core\Auth\Empresas\AltaDeEmpresa;
use Core\Auth\Tenancy\Tenancy;
use Core\Billing\EstadoDeSuscripcion;
use Core\Billing\Suscripcion;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Permisos\AsignacionDeRol;
use Pos\Infrastructure\Permisos\Persona;
use Pos\Infrastructure\Permisos\Rol;

final class AbrirEmpresa
{
    private const string MOTIVO = 'Alta de la empresa';

    public static function crear(
        string $ruc,
        string $razonSocial,
        string $plan,
        string $nombreDelDueno,
        string $correo,
        string $hechoPor,
        EstadoDeSuscripcion $estado = EstadoDeSuscripcion::Activa,
        ?int $mensualidadCent = null,
        ?string $firmadaEn = null,
    ): EmpresaAbierta {
        return AltaDeEmpresa::crear($ruc, $razonSocial, $plan, function () use ($nombreDelDueno, $correo, $hechoPor, $estado, $mensualidadCent, $firmadaEn): EmpresaAbierta {
            DB::table('empresa')->where('id', Tenancy::actual())->update([
                'estado_suscripcion' => $estado->value, 'mensualidad_cent' => $mensualidadCent, 'firmada_en' => $firmadaEn,
            ]);
            Suscripcion::abrir(self::MOTIVO, $hechoPor);
            $persona = Persona::query()->create(['nombre' => $nombreDelDueno, 'usuario_pos' => 'principal', 'puesto' => 'Dueño']);
            $rol = Rol::query()->where('de_fabrica', true)->where('nombre', RolDeFabrica::Dueno->value)->valueOrFail('id');
            AsignacionDeRol::query()->create(['usuario_id' => $persona->id, 'rol_id' => $rol]);

            return new EmpresaAbierta(Tenancy::actual(), self::direccion(Accesos::crearEnlace($persona->id, $correo)));
        });
    }

    public static function direccion(string $enlace): string
    {
        return config()->string('acceso.direccion_del_panel')."/crear-contrasena#$enlace";
    }
}
