<?php

namespace Violaciones\Validacion;

use Illuminate\Http\Request;

final class ValidaSinRigor
{
    /** @return array<string, mixed> */
    public function crear(Request $peticion): array
    {
        return $peticion->validate([
            'nombre' => 'required|string',
            'precio_cent' => 'required|integer',
            'color' => ['hex_color'],
            'orden' => 'integer:strict',
        ]);
    }

    /** @return array<string, string> */
    public function rules(): array
    {
        return ['cantidad_mil' => 'integer|min:1'];
    }
}
