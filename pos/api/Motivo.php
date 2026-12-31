<?php

namespace Pos\Api;

use Illuminate\Http\Request;

final class Motivo
{
    public static function de(Request $peticion): string
    {
        $peticion->validate(['motivo' => ['required', 'string', 'max:200']]);

        return $peticion->string('motivo')->value();
    }
}
