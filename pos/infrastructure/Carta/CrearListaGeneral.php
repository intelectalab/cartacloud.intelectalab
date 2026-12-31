<?php

namespace Pos\Infrastructure\Carta;

use Core\Auth\Tenancy\EmpresaCreada;
use Core\Auth\Tenancy\Tenancy;

final class CrearListaGeneral
{
    public function handle(EmpresaCreada $evento): void
    {
        Tenancy::ejecutarComo($evento->tenantId, fn () => ListaDePrecio::query()->create(['nombre' => 'General']));
    }
}
