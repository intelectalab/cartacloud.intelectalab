<?php

namespace Pos\Api\Sincronizacion;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Pos\Api\Dispositivos\ExigirDispositivo;
use Pos\Application\Sincronizacion\RecibirOperaciones;

final readonly class CargaController
{
    public function __construct(private RecibirOperaciones $recibir) {}

    public function __invoke(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'hora_dispositivo' => ['required', 'date'],
            'version_app' => ['nullable', 'string', 'max:40'],
            'en_cola' => ['nullable', 'integer:strict', 'min:0', 'max:1000000'],
            'operaciones' => ['present', 'list', 'max:'.config()->integer('dispositivos.operaciones_por_lote')],
            'operaciones.*' => ['array'],
            'operaciones.*.operacion_uuid' => ['required', 'uuid', 'distinct:ignore_case'],
            'operaciones.*.secuencia_local' => ['required', 'integer:strict', 'min:1'],
        ]);
        /** @var list<array<string, mixed>> $operaciones */
        $operaciones = $peticion->array('operaciones');
        self::exigirOrden(array_column($operaciones, 'secuencia_local'));
        $dispositivo = ExigirDispositivo::de($peticion);
        $version = $peticion->input('version_app');

        return new JsonResponse([
            'resultados' => $this->recibir->recibir($dispositivo, $operaciones, Carbon::parse($peticion->string('hora_dispositivo')->value()), is_string($version) ? $version : null,
                $peticion->filled('en_cola') ? $peticion->integer('en_cola') : null),
            'hora_servidor' => now('UTC')->toIso8601ZuluString('millisecond'),
            'equipo' => $dispositivo->revocado_en === null ? 'activo' : 'revocado',
        ]);
    }

    /** @param  list<mixed>  $secuencias */
    private static function exigirOrden(array $secuencias): void
    {
        $ordenadas = array_unique($secuencias);
        sort($ordenadas);
        if ($ordenadas !== $secuencias) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['operaciones' => 'Envía las operaciones en el orden en que ocurrieron.']);
        }
    }
}
