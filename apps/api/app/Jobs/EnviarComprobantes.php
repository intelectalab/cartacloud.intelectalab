<?php

namespace App\Jobs;

use Core\Auth\Tenancy\TrabajoDeTenant;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Pos\Application\Comprobantes\EnviarPendientes;

final class EnviarComprobantes implements ShouldBeUnique, ShouldQueue
{
    use Queueable, TrabajoDeTenant;

    public int $tries = 1;

    public int $timeout = 900;

    public int $uniqueFor = 900;

    public function handle(EnviarPendientes $envio): void
    {
        $envio->enviar();
    }

    public function uniqueId(): string
    {
        return (string) $this->tenantId;
    }
}
