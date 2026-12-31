<?php

namespace Pos\Api\Eventos;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Infrastructure\Eventos\ResumenDeEventos;

final class ReporteDeEventosController
{
    public function __invoke(Request $peticion): JsonResponse
    {
        $peticion->validate(['desde' => ['nullable', 'date_format:Y-m-d'], 'hasta' => ['nullable', 'date_format:Y-m-d']]);

        return new JsonResponse(ResumenDeEventos::de(
            $peticion->filled('local_id') ? $peticion->integer('local_id') : null,
            $peticion->filled('desde') ? $peticion->string('desde')->value() : null,
            $peticion->filled('hasta') ? $peticion->string('hasta')->value() : null,
        ));
    }
}
