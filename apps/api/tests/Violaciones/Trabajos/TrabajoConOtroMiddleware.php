<?php

namespace Violaciones\Trabajos;

use Core\Auth\Tenancy\TrabajoDeTenant;
use Illuminate\Contracts\Queue\ShouldQueue;

final class TrabajoConOtroMiddleware implements ShouldQueue
{
    use TrabajoDeTenant;

    /** @return list<object> */
    public function middleware(): array
    {
        return [];
    }

    public function handle(): void {}
}
