<?php

namespace Violaciones\Trabajos;

use Core\Auth\Tenancy\TrabajoDeTenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Violaciones\Modelos\ModeloSinTenant;

final class TrabajoConModelo implements ShouldQueue
{
    use TrabajoDeTenant;

    public function __construct(public ?ModeloSinTenant $venta) {}

    public function handle(): void {}
}
