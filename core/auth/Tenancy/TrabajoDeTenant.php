<?php

namespace Core\Auth\Tenancy;

trait TrabajoDeTenant
{
    public ?int $tenantId = null;

    public function deTenant(int $tenantId): static
    {
        $this->tenantId = $tenantId;

        return $this;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new FijarTenantEnTrabajo];
    }
}
