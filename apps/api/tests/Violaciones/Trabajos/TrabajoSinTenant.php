<?php

namespace Violaciones\Trabajos;

use Illuminate\Contracts\Queue\ShouldQueue;

final class TrabajoSinTenant implements ShouldQueue
{
    public function handle(): void {}
}
