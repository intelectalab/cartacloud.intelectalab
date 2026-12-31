<?php

namespace App\Console\Commands;

use Core\Auth\Interno\AccesoInterno;
use Illuminate\Console\Command;

class InvitarAlEquipo extends Command
{
    protected $signature = 'equipo:invitar {nombre} {correo}';

    protected $description = 'Da acceso al panel interno de CartaCloud y muestra el enlace para crear la contraseña';

    public function handle(): int
    {
        $correo = (string) $this->argument('correo');
        if (filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('Escribe un correo válido, como nombre@ejemplo.com.');

            return self::FAILURE;
        }
        $enlace = AccesoInterno::invitar((string) $this->argument('nombre'), $correo);
        $this->info('Listo. Este enlace vence en '.config()->integer('acceso.horas_de_enlace').' horas:');
        $this->line(config()->string('acceso.direccion_del_panel_interno')."/crear-contrasena#$enlace");

        return self::SUCCESS;
    }
}
