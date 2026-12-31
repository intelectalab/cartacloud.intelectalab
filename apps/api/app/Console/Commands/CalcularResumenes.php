<?php

namespace App\Console\Commands;

use Core\Auth\Tenancy\RecorreTenants;
use Illuminate\Console\Command;
use Pos\Infrastructure\Reportes\ResumenesDeVenta;

final class CalcularResumenes extends Command
{
    use RecorreTenants;

    protected $signature = 'resumenes:calcular
        {--tenant= : Identificador de una sola empresa}
        {--desde= : Primer día, como 2026-12-01. Si falta, repasa los últimos días}
        {--hasta= : Último día. Si falta, el último día terminado}';

    protected $description = 'Calcula los resúmenes diarios de ventas y platos. Repetirlo no duplica';

    public function handle(ResumenesDeVenta $resumenes): void
    {
        $filas = 0;
        $this->porCadaTenant(function () use ($resumenes, &$filas): void {
            $filas += $resumenes->calcular(...PeriodoDelComando::de($this, $resumenes));
        });
        $this->info("Filas de resumen al día: $filas");
    }
}
