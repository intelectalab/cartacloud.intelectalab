<?php

namespace Pos\Api\Comercial;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Api\Reportes\PeriodoPedido;
use Pos\Infrastructure\Comercial\ResultadosComerciales;

final class ResultadosController
{
    public function promociones(Request $peticion): JsonResponse
    {
        $periodo = PeriodoPedido::de($peticion);

        return new JsonResponse(['desde' => $periodo->desde, 'hasta' => $periodo->hasta, 'datos' => ResultadosComerciales::dePromociones($periodo)]);
    }

    public function sugerencias(Request $peticion): JsonResponse
    {
        $periodo = PeriodoPedido::de($peticion);

        return new JsonResponse(['desde' => $periodo->desde, 'hasta' => $periodo->hasta, 'datos' => ResultadosComerciales::deSugerencias($periodo)]);
    }
}
