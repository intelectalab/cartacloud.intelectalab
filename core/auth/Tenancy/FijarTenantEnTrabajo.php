<?php

namespace Core\Auth\Tenancy;

use Closure;

final class FijarTenantEnTrabajo
{
    public function handle(object $trabajo, Closure $siguiente): mixed
    {
        $tenantId = $trabajo->tenantId ?? throw new TenantNoFijado;

        return Tenancy::ejecutarComo($tenantId, fn () => $siguiente($trabajo));
    }
}
