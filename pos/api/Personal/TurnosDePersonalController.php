<?php

namespace Pos\Api\Personal;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pos\Api\Motivo;
use Pos\Api\Periodo;
use Pos\Application\Personal\AdministrarPersonal;
use Pos\Infrastructure\Personal\TurnoPersonal;

final readonly class TurnosDePersonalController
{
    public function __construct(private AdministrarPersonal $personal) {}

    public function listar(Request $peticion): JsonResponse
    {
        $periodo = Periodo::de($peticion);
        $consulta = TurnoPersonal::query()->whereNull('anulado_en')->whereBetween('fecha', [$periodo->desde, $periodo->hasta])
            ->when($periodo->localId !== null, fn ($turnos) => $turnos->where('local_id', $periodo->localId));

        return Pagina::de($peticion, $consulta, new Orden('turnos-personal', ['fecha' => 'asc', 'inicio' => 'asc']), self::presentar(...));
    }

    public function crear(Request $peticion): JsonResponse
    {
        /** @var array{local_id: int, usuario_id: int, fecha: string, inicio: string, fin: string, puesto?: string|null} $datos */
        $datos = $peticion->validate([
            'local_id' => ['required', 'integer:strict'],
            'usuario_id' => ['required', 'integer:strict'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'inicio' => ['required', 'date_format:H:i'],
            'fin' => ['required', 'date_format:H:i'],
            'puesto' => ['nullable', 'string', 'max:80'],
        ]);

        return new JsonResponse(self::presentar($this->personal->programar($datos)), 201);
    }

    public function editar(Request $peticion, int $programado): JsonResponse
    {
        /** @var array<string, string|null> $datos */
        $datos = $peticion->validate([
            'fecha' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'inicio' => ['sometimes', 'required', 'date_format:H:i'],
            'fin' => ['sometimes', 'required', 'date_format:H:i'],
            'puesto' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);

        return new JsonResponse(self::presentar($this->personal->cambiarTurno($programado, $datos)));
    }

    public function anular(Request $peticion, int $programado): Response
    {
        $this->personal->anularTurno($programado, Motivo::de($peticion));

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private static function presentar(TurnoPersonal $turno): array
    {
        $programado = $turno->programado();

        return [
            ...$turno->only(['id', 'local_id', 'usuario_id', 'fecha', 'puesto', 'costo_hora_cent']),
            'inicio' => substr($turno->inicio, 0, 5),
            'fin' => substr($turno->fin, 0, 5),
            'segundos' => $programado->segundos,
            'costo_cent' => $programado->costoCent(),
        ];
    }
}
