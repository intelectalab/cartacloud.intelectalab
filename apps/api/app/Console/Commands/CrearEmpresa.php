<?php

namespace App\Console\Commands;

use Core\Auth\Acceso\Accesos;
use Core\Auth\Empresas\AltaDeEmpresa;
use Illuminate\Console\Command;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Permisos\AsignacionDeRol;
use Pos\Infrastructure\Permisos\Persona;
use Pos\Infrastructure\Permisos\Rol;

class CrearEmpresa extends Command
{
    protected $signature = 'empresa:crear {ruc} {razon_social} {nombre_del_dueno} {correo} {--plan=local}';

    protected $description = 'Crea una empresa con su dueño y muestra el enlace para crear su contraseña';

    public function handle(): int
    {
        $ruc = (string) $this->argument('ruc');
        $correo = (string) $this->argument('correo');
        $plan = (string) $this->option('plan');
        if (preg_match('/^[12]\d{10}$/', $ruc) !== 1 || filter_var($correo, FILTER_VALIDATE_EMAIL) === false || ! in_array($plan, ['mostrador', 'local', 'cadena'], true)) {
            $this->error('Revisa los datos: el RUC tiene 11 cifras, el correo debe ser válido y el plan es mostrador, local o cadena.');

            return self::FAILURE;
        }

        $enlace = AltaDeEmpresa::crear($ruc, (string) $this->argument('razon_social'), $plan, function () use ($correo): string {
            $persona = Persona::query()->create(['nombre' => (string) $this->argument('nombre_del_dueno'), 'usuario_pos' => 'principal', 'puesto' => 'Dueño']);
            $rol = Rol::query()->where('de_fabrica', true)->where('nombre', RolDeFabrica::Dueno->value)->valueOrFail('id');
            AsignacionDeRol::query()->create(['usuario_id' => $persona->id, 'rol_id' => $rol]);

            return Accesos::crearEnlace($persona->id, $correo);
        });

        $this->info('Empresa creada. Comparte este enlace con el dueño; vence en '.config()->integer('acceso.horas_de_enlace').' horas:');
        $this->line(config()->string('acceso.direccion_del_panel')."/crear-contrasena#$enlace");

        return self::SUCCESS;
    }
}
