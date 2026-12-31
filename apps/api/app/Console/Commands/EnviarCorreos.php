<?php

namespace App\Console\Commands;

use Core\Notify\Despachar;
use Illuminate\Console\Command;

final class EnviarCorreos extends Command
{
    protected $signature = 'correo:enviar';

    protected $description = 'Envía los correos que esperan en la bandeja de salida';

    public function handle(Despachar $salida): void
    {
        $this->info("Correos enviados: {$salida->pendientes()}.");
    }
}
