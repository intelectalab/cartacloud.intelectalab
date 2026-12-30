<?php

namespace Violaciones\Pos\Domain;

final class UsaAyudaGlobal
{
    public function ejecutar(): mixed
    {
        return config('app.name');
    }
}
