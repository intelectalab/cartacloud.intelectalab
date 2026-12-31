<?php

namespace App\Console\Commands;

use Core\Auth\Tenancy\RecorreTenants;
use Illuminate\Console\Command;
use Pos\Application\Avisos\AvisosPorCorreo;
use Pos\Application\Empresas\VigilarLocales as Vigilancia;

final class VigilarLocales extends Command
{
    use RecorreTenants;

    protected $signature = 'locales:vigilar {--tenant= : Identificador de una sola empresa}';

    protected $description = 'Avisa al equipo interno qué locales dejaron de facturar';

    public function handle(): void
    {
        $nuevas = 0;
        $this->porCadaTenant(function () use (&$nuevas): void {
            $nuevas += Vigilancia::revisar();
        });

        AvisosPorCorreo::localesSinFacturar($nuevas);
        $this->info("Alertas nuevas: $nuevas.");
    }
}
