<?php

namespace Violaciones\Pos\Domain;

use App\Providers\AppServiceProvider;

final class UsaApp
{
    public function ejecutar(): mixed
    {
        return AppServiceProvider::class;
    }
}
