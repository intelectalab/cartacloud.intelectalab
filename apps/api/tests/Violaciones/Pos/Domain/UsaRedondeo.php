<?php

namespace Violaciones\Pos\Domain;

final class UsaRedondeo
{
    public function ejecutar(): mixed
    {
        return round(1.5);
    }
}
