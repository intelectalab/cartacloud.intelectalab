<?php

namespace Violaciones\Core;

use Pos\Domain\Venta;

final class UsaPos
{
    public function ejecutar(): mixed
    {
        return Venta::class;
    }
}
