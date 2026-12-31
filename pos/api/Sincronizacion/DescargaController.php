<?php

namespace Pos\Api\Sincronizacion;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Api\Dispositivos\ExigirDispositivo;
use Pos\Application\Sincronizacion\DescargarLocal;

final readonly class DescargaController
{
    public function __construct(private DescargarLocal $descargar) {}

    public function __invoke(Request $peticion): JsonResponse
    {
        $marca = $peticion->query('desde');
        $descarga = $this->descargar->desde(ExigirDispositivo::de($peticion), is_string($marca) ? $marca : null);

        return new JsonResponse([
            ...$descarga,
            'entidades' => (object) $descarga['entidades'],
            'hora_servidor' => now('UTC')->toIso8601ZuluString('millisecond'),
        ]);
    }
}
