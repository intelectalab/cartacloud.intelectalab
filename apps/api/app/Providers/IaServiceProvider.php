<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Pos\Infrastructure\IA\OpenAi;
use Pos\Infrastructure\IA\Proveedor;

class IaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Proveedor::class, OpenAi::class);
    }
}
