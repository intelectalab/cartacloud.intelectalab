<?php

namespace App\Providers;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class TenancyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(
            [ConnectionEstablished::class, TransactionRolledBack::class],
            fn (ConnectionEstablished|TransactionRolledBack $evento) => Tenancy::sincronizar($evento->connection),
        );
    }
}
