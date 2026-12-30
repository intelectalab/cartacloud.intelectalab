<?php

namespace Core\Api;

use Core\Auth\Tenancy\RecorreTenants;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class VaciarRespuestas extends Command
{
    use RecorreTenants;

    protected $signature = 'api:vaciar-respuestas {--tenant= : Identificador de una sola empresa}';

    protected $description = 'Vacía las respuestas guardadas de operaciones con más días que los permitidos';

    public function handle(): void
    {
        $dias = config()->integer('api.dias_de_respuesta');
        $vaciadas = 0;
        $this->porCadaTenant(function () use ($dias, &$vaciadas): void {
            $vaciadas += OperacionEnLinea::query()
                ->whereNull('respuesta_borrada_en')
                ->whereRaw('creado_en <= now() - make_interval(days => ?)', [$dias])
                ->update(['respuesta' => null, 'respuesta_borrada_en' => DB::raw('now()')]);
        });

        $this->info("Respuestas vaciadas: $vaciadas");
    }
}
