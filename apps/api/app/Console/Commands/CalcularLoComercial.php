<?php

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\RecorreTenants;
use Illuminate\Console\Command;
use Pos\Application\Comercial\AdministrarPuntos;
use Pos\Application\Comercial\CalcularSugerencias;

final class CalcularLoComercial extends Command
{
    use RecorreTenants;

    protected $signature = 'comercial:calcular {--tenant= : Identificador de una sola empresa}';

    protected $description = 'Calcula las sugerencias de venta de cada local y vence los puntos antiguos';

    public function handle(): void
    {
        $sugerencias = 0;
        $vencidos = 0;
        $this->porCadaTenant(function () use (&$sugerencias, &$vencidos): void {
            $sugerencias += CalcularSugerencias::deTodosLosLocales();
            $vencidos += AdministrarPuntos::vencer(CarbonImmutable::now());
        });

        $this->info("Sugerencias: $sugerencias. Puntos vencidos: $vencidos.");
    }
}
