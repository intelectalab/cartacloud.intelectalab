<?php

namespace Pos\Api\Personal;

use Core\Api\Orden;
use Core\Api\Pagina;
use Core\Auth\PersonaActual;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pos\Api\Busqueda;
use Pos\Api\Periodo;
use Pos\Application\Personal\AdministrarPersonal;
use Pos\Application\Personal\InformeLaboral;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Pos\Infrastructure\Permisos\Persona;
use Pos\Infrastructure\Personal\PersonalDelLocal;

final readonly class PersonalController
{
    public function __construct(private AdministrarPersonal $personal, private AsignacionesGuardadas $asignaciones) {}

    public function listar(Request $peticion): JsonResponse
    {
        $consulta = PersonalDelLocal::activo(
            $peticion->filled('local_id') ? $peticion->integer('local_id') : null,
            $this->asignaciones->permisosDe(PersonaActual::exigir())->tiene(Capacidad::PersonalProgramar, null),
        );
        Busqueda::aplicar($peticion, $consulta, ['nombre', 'puesto']);

        return Pagina::de($peticion, $consulta, new Orden('personal', ['nombre' => 'asc']), fn (Persona $persona): array => [
            ...$persona->only(['id', 'nombre', 'puesto', 'costo_hora_cent']),
            'locales' => $persona->asignaciones->pluck('local_id')->filter()->unique()->values()->all(),
            'toda_la_empresa' => $persona->asignaciones->pluck('local_id')->containsStrict(null),
        ]);
    }

    public function ponerCosto(Request $peticion, int $usuario): Response
    {
        $peticion->validate(['costo_hora_cent' => ['required', 'integer:strict', 'min:0', 'max:10000000']]);
        $this->personal->ponerCosto($usuario, $peticion->integer('costo_hora_cent'));

        return response()->noContent();
    }

    public function costoLaboral(Request $peticion): JsonResponse
    {
        $periodo = Periodo::de($peticion);

        return new JsonResponse(InformeLaboral::calcular($periodo->localId, $periodo->desde, $periodo->hasta));
    }
}
