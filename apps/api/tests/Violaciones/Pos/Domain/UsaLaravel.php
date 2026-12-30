<?php

namespace Violaciones\Pos\Domain;

use Illuminate\Support\Str;

final class UsaLaravel
{
    public function ejecutar(): mixed
    {
        return Str::upper('a');
    }
}
