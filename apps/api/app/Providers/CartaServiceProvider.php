<?php

namespace App\Providers;

use Core\Auth\Tenancy\EmpresaCreada;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Pos\Infrastructure\Carta\CrearListaGeneral;

class CartaServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(EmpresaCreada::class, CrearListaGeneral::class);
    }
}
