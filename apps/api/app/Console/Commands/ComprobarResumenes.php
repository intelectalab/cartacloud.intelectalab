<?php

namespace App\Console\Commands;

use Core\Auth\Tenancy\RecorreTenants;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Console\Command;
use Pos\Infrastructure\Reportes\ResumenesDeVenta;

final class ComprobarResumenes extends Command
{
    use RecorreTenants;

    protected $signature = 'resumenes:comprobar
        {--tenant= : Identificador de una sola empresa}
        {--desde= : Primer día, como 2026-12-01. Si falta, repasa los últimos días}
        {--hasta= : Último día. Si falta, el último día terminado}';

    protected $description = 'Comprueba que los resúmenes diarios coincidan con las ventas';

    public function handle(ResumenesDeVenta $resumenes): int
    {
        $hallazgos = [];
        $this->porCadaTenant(function () use ($resumenes, &$hallazgos): void {
            foreach ($resumenes->diferencias(...PeriodoDelComando::de($this, $resumenes)) as $diferencia) {
                $hallazgos[] = 'empresa '.Tenancy::actual().": $diferencia";
            }
        });
        if ($hallazgos === []) {
            $this->info('Los resúmenes coinciden con las ventas');

            return self::SUCCESS;
        }
        array_map($this->error(...), $hallazgos);

        return self::FAILURE;
    }
}
