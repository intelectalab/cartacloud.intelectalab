<?php

namespace App\Console\Commands;

use App\Jobs\EnviarComprobantes;
use Core\Auth\Tenancy\RecorreTenants;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Console\Command;
use Pos\Infrastructure\Comprobantes\ConexionConSunat;
use Pos\Infrastructure\Comprobantes\Credencial;

final class EnviarASunat extends Command
{
    use RecorreTenants;

    protected $signature = 'sunat:enviar {--tenant= : Identificador de una sola empresa}';

    protected $description = 'Envía a SUNAT los comprobantes, resúmenes y bajas pendientes';

    public function handle(): void
    {
        if (ConexionConSunat::ambiente() === null) {
            $this->info('El envío a SUNAT está apagado. No se envió nada.');

            return;
        }

        $empresas = 0;
        $this->porCadaTenant(function () use (&$empresas): void {
            if (Credencial::query()->whereNull('retirada_en')->whereNull('clave_rechazada_en')->exists()) {
                dispatch(new EnviarComprobantes()->deTenant(Tenancy::actual()));
                $empresas++;
            }
        });

        $this->info("Empresas con envío: $empresas.");
    }
}
