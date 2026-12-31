<?php

namespace App\Providers;

use Core\Sunat\Envio\ServicioDeSunat;
use Illuminate\Support\ServiceProvider;
use Pos\Infrastructure\Comprobantes\ConexionConSunat;

class SunatServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ServicioDeSunat::class, ConexionConSunat::servicio(...));
    }
}
