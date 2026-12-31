<?php

namespace Pos\Api\Canales;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Api\Busqueda;
use Pos\Api\Periodo;
use Pos\Application\Canales\Fila;
use Pos\Infrastructure\Canales\GrupoEnFila;
use Pos\Infrastructure\Canales\ReporteDeLaFila;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Permisos\Local;

final class FilaController
{
    public function listar(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'estado' => ['nullable', 'in:esperando,sentado,se_fue,cancelo'],
        ]);
        Fechas::revisar($peticion);
        $localId = $peticion->integer('local_id');
        $estado = $peticion->string('estado')->value();
        if (! $peticion->hasAny(['desde', 'hasta', 'q']) && in_array($estado, ['', 'esperando'], true)) {
            return new JsonResponse(['datos' => Fila::esperando($localId)->orderBy('registrado_en')->orderBy('id')->get()
                ->map(self::presentar(...))->all(), 'siguiente_cursor' => null]);
        }
        $consulta = $estado === 'esperando' ? Fila::esperando($localId) : GrupoEnFila::query()->where('local_id', $localId)
            ->when($estado !== '', fn ($grupos) => $grupos->where('resultado', $estado));
        Calendario::enPeriodo($consulta, 'registrado_en', $localId, $peticion->string('desde')->value() ?: null, $peticion->string('hasta')->value() ?: null);
        Busqueda::aplicar($peticion, $consulta, ['nombre', 'telefono']);

        return Pagina::de($peticion, $consulta, new Orden('fila', ['registrado_en' => 'desc']), self::presentar(...));
    }

    public function ver(string $espera): JsonResponse
    {
        return new JsonResponse(self::presentar(GrupoEnFila::query()->findOrFail($espera)));
    }

    public function agregar(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate([
            'local_id' => ['required', 'integer:strict'],
            'nombre' => ['required', 'string', 'max:80'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'personas' => ['required', 'integer:strict', 'min:1', 'max:100'],
        ]);

        return new JsonResponse(self::presentar(Fila::unirse(Local::query()->findOrFail($peticion->integer('local_id')), $datos)), 201);
    }

    public function avisar(string $espera): JsonResponse
    {
        return new JsonResponse(self::presentar(Fila::avisar($espera)));
    }

    public function resolver(Request $peticion, string $espera): JsonResponse
    {
        $peticion->validate(['resultado' => ['required', 'in:sentado,se_fue,cancelo']]);

        return new JsonResponse(self::presentar(Fila::resolver($espera, $peticion->string('resultado')->value())));
    }

    public function reporte(Request $peticion): JsonResponse
    {
        $periodo = Periodo::de($peticion);

        return new JsonResponse(ReporteDeLaFila::de($peticion->integer('local_id'), $periodo->desde, $periodo->hasta));
    }

    /** @return array<string, mixed> */
    private static function presentar(GrupoEnFila $grupo): array
    {
        $lugar = $grupo->resultado === null ? Fila::lugarDe($grupo) : ['posicion' => null, 'estimado_min' => $grupo->estimado_min];

        return [
            ...$grupo->only(['id', 'local_id', 'nombre', 'telefono', 'personas', 'resultado']), ...$lugar,
            'registrado_en' => $grupo->registrado_en->toIso8601ZuluString(), 'avisado_en' => $grupo->avisado_en?->toIso8601ZuluString(),
            'enlace' => $grupo->seguimiento === null ? null : config()->string('canales.direccion_publica')."/fila/$grupo->seguimiento",
        ];
    }
}
