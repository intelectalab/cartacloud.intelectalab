<?php

namespace Pos\Api\Comercial;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Application\Comercial\ErrorComercial;
use Pos\Application\Comercial\ImportarCarta;
use Pos\Application\Comercial\PlantillaDeCarta;
use Pos\Application\Comercial\RevisarCarta;

final class ImportacionController
{
    public function plantilla(): JsonResponse
    {
        return new JsonResponse(['nombre' => 'plantilla-carta.xlsx', 'contenido_base64' => base64_encode(PlantillaDeCarta::crear())]);
    }

    public function revisar(Request $peticion): JsonResponse
    {
        return new JsonResponse(RevisarCarta::leer(self::archivo($peticion))->resumen());
    }

    public function guardar(Request $peticion): JsonResponse
    {
        return new JsonResponse(ImportarCarta::guardar(self::archivo($peticion)), 201);
    }

    private static function archivo(Request $peticion): string
    {
        $peticion->validate(['archivo' => ['required', 'string']]);
        $contenido = base64_decode($peticion->string('archivo')->value(), true);
        if ($contenido === false || strlen($contenido) > config()->integer('comercial.bytes_por_archivo')) {
            throw ErrorComercial::ArchivoIlegible->problema();
        }

        return $contenido;
    }
}
