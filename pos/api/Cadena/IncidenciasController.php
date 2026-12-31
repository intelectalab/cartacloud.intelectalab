<?php

namespace Pos\Api\Cadena;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pos\Api\Costeo\Nombres;
use Pos\Api\EnUtc;
use Pos\Application\Cadena\AtenderIncidencias;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Cadena\Incidencia;
use Pos\Infrastructure\Cadena\ItemDePlantilla;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Permisos\Persona;

final readonly class IncidenciasController
{
    private const array QUIEN_LAS_VE = [Capacidad::TurnoCerrar, Capacidad::ReporteOperativo];

    public function __construct(private Alcance $alcance) {}

    public function listar(Request $peticion): JsonResponse
    {
        $locales = $this->alcance->locales($peticion, ...self::QUIEN_LAS_VE);
        $peticion->validate(['estado' => ['nullable', 'in:abierta,en_curso,resuelta'], 'ejecucion_id' => ['nullable', 'uuid']]);
        $consulta = self::consulta()->whereIn('local_id', $locales)
            ->when($peticion->filled('estado'), fn (Builder $una) => $una->where('estado', $peticion->string('estado')->value()))
            ->when($peticion->filled('ejecucion_id'), fn (Builder $una) => $una->where('ejecucion_id', $peticion->string('ejecucion_id')->value()));
        Filtros::porDiaDelLocal($peticion, $consulta, 'creado_en');
        Filtros::porResponsable($peticion, $consulta, ['reportado_por', 'atendida_por']);
        Filtros::porTexto($peticion, $consulta, ['descripcion', 'solucion'], [
            'local_id' => Local::query(), 'reportado_por' => Persona::query(), 'atendida_por' => Persona::query(),
        ]);

        return Pagina::de($peticion, $consulta, new Orden('incidencias', ['creado_en' => 'desc'], 'id'), self::presentar(...));
    }

    public function ver(int $incidencia): JsonResponse
    {
        $una = self::consulta()->findOrFail($incidencia);
        $this->alcance->exigir($una->local_id, ...self::QUIEN_LAS_VE);

        return new JsonResponse(self::presentar($una));
    }

    public function reportar(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'descripcion' => ['required', 'string', 'max:500'],
            'ejecucion_id' => ['nullable', 'uuid'],
            'item_id' => ['nullable', 'integer:strict', 'min:1'],
        ]);

        return new JsonResponse(['id' => AtenderIncidencias::reportar(
            $peticion->integer('local_id'),
            $peticion->string('descripcion')->value(),
            $peticion->filled('ejecucion_id') ? $peticion->string('ejecucion_id')->value() : null,
            $peticion->filled('item_id') ? $peticion->integer('item_id') : null,
        )->id], 201);
    }

    public function atender(int $incidencia): Response
    {
        AtenderIncidencias::atender($incidencia);

        return response()->noContent();
    }

    public function resolver(Request $peticion, int $incidencia): Response
    {
        $peticion->validate(['solucion' => ['required', 'string', 'max:500']]);
        AtenderIncidencias::resolver($incidencia, $peticion->string('solucion')->value());

        return response()->noContent();
    }

    /** @return Builder<Incidencia> */
    private static function consulta(): Builder
    {
        $consulta = Nombres::agregar(Incidencia::query(), 'item_id', ItemDePlantilla::query(), 'texto');
        $consulta = Nombres::agregar($consulta, 'local_id', Local::query());
        $consulta = Nombres::agregar($consulta, 'reportado_por', Persona::query());

        return Nombres::agregar($consulta, 'atendida_por', Persona::query());
    }

    /** @return array<string, mixed> */
    private static function presentar(Incidencia $una): array
    {
        return [
            ...$una->only(['id', 'local_id', 'ejecucion_id', 'descripcion', 'estado', 'solucion']),
            'local' => $una->getAttribute('nombre_de_local_id'),
            'punto' => $una->getAttribute('nombre_de_item_id'),
            'reporto' => $una->getAttribute('nombre_de_reportado_por'),
            'atendio' => $una->getAttribute('nombre_de_atendida_por'),
            'creado_en' => EnUtc::de($una->creado_en),
            'resuelta_en' => EnUtc::de($una->resuelta_en),
        ];
    }
}
