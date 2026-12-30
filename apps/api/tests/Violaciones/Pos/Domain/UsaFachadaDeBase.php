<?php

namespace Violaciones\Pos\Domain;

final class UsaFachadaDeBase
{
    public function ejecutar(): mixed
    {
        return \DB::select('select 1');
    }
}
