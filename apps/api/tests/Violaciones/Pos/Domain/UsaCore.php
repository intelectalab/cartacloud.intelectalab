<?php

namespace Violaciones\Pos\Domain;

use Core\Sunat\Emisor;

final class UsaCore
{
    public function ejecutar(): mixed
    {
        return Emisor::class;
    }
}
