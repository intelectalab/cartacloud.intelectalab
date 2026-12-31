<?php

namespace App\Console\Commands;

use Core\Auth\Tenancy\RecorreTenants;
use Illuminate\Console\Command;
use Pos\Application\Pronostico\DetectarAnomalias;
use Pos\Application\Pronostico\PlanConPronostico;
use Pos\Application\Pronostico\PronosticarLocal;
use Pos\Application\Pronostico\ResumirDia;
use Pos\Infrastructure\Permisos\Local;
use Throwable;

final class CalcularPronosticos extends Command
{
    use RecorreTenants;

    protected $signature = 'pronostico:calcular {--tenant= : Identificador de una sola empresa}';

    protected $description = 'Calcula el pronóstico, las cifras fuera de lo habitual y el resumen del día de cada empresa';

    public function handle(ResumirDia $resumen): int
    {
        $fallas = 0;
        $intentar = function (callable $tarea) use (&$fallas): void {
            try {
                $tarea();
            } catch (Throwable $falla) {
                report($falla);
                $fallas++;
            }
        };
        $this->porCadaTenant(function () use ($resumen, $intentar): void {
            if (! PlanConPronostico::loIncluye()) {
                return;
            }
            foreach (Local::query()->where('activo', true)->pluck('id') as $localId) {
                $intentar(fn () => PronosticarLocal::guardar((int) $localId));
                $intentar(fn () => DetectarAnomalias::enLocal((int) $localId));
            }
            $intentar(fn () => $resumen->guardar(ResumirDia::ayer()));
        });
        $fallas === 0 ? $this->info('Listo.') : $this->error("No se pudieron completar $fallas cálculos. Revisa el registro de errores.");

        return $fallas === 0 ? self::SUCCESS : self::FAILURE;
    }
}
