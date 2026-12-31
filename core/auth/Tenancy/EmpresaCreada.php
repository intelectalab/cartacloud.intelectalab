<?php

namespace Core\Auth\Tenancy;

final readonly class EmpresaCreada
{
    public function __construct(public int $tenantId) {}
}
