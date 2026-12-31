<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Pos\Infrastructure\IA\TopeDePlan;

class CambiarTopeDeIa extends Command
{
    private const int MC_POR_CENTIMO = 1000;

    protected $signature = 'ia:cambiar-tope {plan : mostrador, local o cadena} {soles : Gasto máximo de IA al mes por empresa}';

    protected $description = 'Cambia el gasto máximo de IA al mes de un plan';

    public function handle(): int
    {
        $plan = (string) $this->argument('plan');
        $centimos = Decimal::aEntero((string) $this->argument('soles'), 2);
        if (! in_array($plan, ['mostrador', 'local', 'cadena'], true) || $centimos === null) {
            $this->error('Revisa los datos: el plan es mostrador, local o cadena, y el monto va en soles, por ejemplo 4.50.');

            return self::FAILURE;
        }

        TopeDePlan::cambiar($plan, $centimos * self::MC_POR_CENTIMO);
        $this->info("Listo. El plan $plan puede gastar hasta S/ {$this->argument('soles')} de IA al mes por empresa.");

        return self::SUCCESS;
    }
}
