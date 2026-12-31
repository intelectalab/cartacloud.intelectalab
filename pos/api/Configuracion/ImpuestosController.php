<?php

namespace Pos\Api\Configuracion;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Application\Configuracion\RegistrarRegimen;
use Pos\Infrastructure\Configuracion\TasasDeLaEmpresa;
use Pos\Infrastructure\Costeo\Calendario;

final class ImpuestosController
{
    public function ver(Request $peticion): JsonResponse
    {
        $peticion->validate(['fecha' => ['sometimes', 'date_format:Y-m-d']]);

        return self::tasas($peticion->string('fecha')->value() ?: Calendario::hoy());
    }

    public function registrar(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'regimen' => ['required', 'string', 'in:general,restaurante_mype'],
            'vigente_desde' => ['required', 'date_format:Y-m-d'],
        ]);
        $desde = $peticion->string('vigente_desde')->value();
        RegistrarRegimen::desde($peticion->string('regimen')->value(), $desde);

        return self::tasas($desde)->setStatusCode(201);
    }

    private static function tasas(string $fecha): JsonResponse
    {
        return new JsonResponse([...TasasDeLaEmpresa::en($fecha), 'regimenes' => TasasDeLaEmpresa::regimenes()]);
    }
}
