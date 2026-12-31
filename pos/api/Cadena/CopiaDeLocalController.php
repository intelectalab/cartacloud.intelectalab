<?php

namespace Pos\Api\Cadena;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Application\Cadena\CopiarLocal;

final class CopiaDeLocalController
{
    public function ver(int $local): JsonResponse
    {
        return new JsonResponse(CopiarLocal::previa($local));
    }

    public function copiar(Request $peticion, int $local): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'direccion' => ['required', 'string', 'max:200'],
            'ubigeo' => ['sometimes', 'nullable', 'digits:6'],
            'codigo_sunat' => ['required', 'digits:4'],
        ]);

        return new JsonResponse(CopiarLocal::copiar($local, $datos)->only(['id', 'nombre']), 201);
    }
}
