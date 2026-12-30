<?php

namespace Core\Auth\Tenancy;

use LogicException;

final class TenantAjeno extends LogicException
{
    public function __construct()
    {
        parent::__construct('El registro pertenece a otra empresa.');
    }
}
