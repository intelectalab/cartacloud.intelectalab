<?php

namespace Core\Auth\Tenancy;

use LogicException;

final class TenantNoFijado extends LogicException
{
    public function __construct()
    {
        parent::__construct('No hay una empresa fijada para esta operación.');
    }
}
