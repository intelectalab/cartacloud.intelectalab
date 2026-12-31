<?php

namespace Pos\Api\Cadena;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pos\Api\Busqueda;
use Pos\Api\Motivo;
use Pos\Application\Cadena\AdministrarListas;
use Pos\Infrastructure\Cadena\ItemDePlantilla;
use Pos\Infrastructure\Cadena\Plantilla;

final class PlantillasController
{
    public function listar(Request $peticion): JsonResponse
    {
        $peticion->validate(['activas' => ['nullable', 'in:true,false'], 'momento' => ['nullable', 'in:apertura,cierre,auditoria']]);
        $consulta = Plantilla::query()->select('checklist_plantilla.*')
            ->selectSub(ItemDePlantilla::query()->selectRaw('count(*)')->whereColumn('plantilla_id', 'checklist_plantilla.id')->whereNull('retirado_en'), 'puntos')
            ->when($peticion->filled('activas'), fn (Builder $listas) => $listas->where('activa', $peticion->boolean('activas')))
            ->when($peticion->filled('momento'), fn (Builder $listas) => $listas->where('momento', $peticion->string('momento')->value()));
        Busqueda::aplicar($peticion, $consulta, ['nombre']);

        return Pagina::de($peticion, $consulta, new Orden('listas-control', ['nombre' => 'asc'], 'id'), fn (Plantilla $plantilla): array => [
            ...self::presentar($plantilla), 'puntos' => $plantilla->getAttribute('puntos'),
        ]);
    }

    public function ver(int $plantilla): JsonResponse
    {
        return new JsonResponse(self::detalle(Plantilla::query()->findOrFail($plantilla)));
    }

    public function crear(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'momento' => ['required', 'in:apertura,cierre,auditoria'],
            'items' => ['required', 'array', 'list', 'min:1', 'max:60'],
            'items.*.texto' => ['required', 'string', 'max:200'],
            'items.*.obligatorio' => ['required', 'boolean:strict'],
            'items.*.exige_foto' => ['required', 'boolean:strict'],
            'items.*.peso' => ['required', 'integer:strict', 'min:1', 'max:100'],
        ]);

        return new JsonResponse(self::detalle(AdministrarListas::crear(
            $peticion->string('nombre')->value(), $peticion->string('momento')->value(), self::items($peticion),
        )), 201);
    }

    public function editar(Request $peticion, int $plantilla): JsonResponse
    {
        $peticion->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:120'],
            'items' => ['sometimes', 'required', 'array', 'list', 'min:1', 'max:60'],
            'items.*.id' => ['nullable', 'integer:strict', 'min:1', 'distinct'],
            'items.*.texto' => ['required', 'string', 'max:200'],
            'items.*.obligatorio' => ['required', 'boolean:strict'],
            'items.*.exige_foto' => ['required', 'boolean:strict'],
            'items.*.peso' => ['required', 'integer:strict', 'min:1', 'max:100'],
        ]);

        return new JsonResponse(self::detalle(AdministrarListas::editar(
            $plantilla,
            $peticion->has('nombre') ? $peticion->string('nombre')->value() : null,
            $peticion->has('items') ? self::items($peticion) : null,
        )));
    }

    public function archivar(Request $peticion, int $plantilla): Response
    {
        AdministrarListas::archivar($plantilla, Motivo::de($peticion));

        return response()->noContent();
    }

    public function reactivar(int $plantilla): Response
    {
        AdministrarListas::reactivar($plantilla);

        return response()->noContent();
    }

    /** @return list<array<string, mixed>> */
    private static function items(Request $peticion): array
    {
        /** @var list<array<string, mixed>> $items */
        $items = array_values($peticion->array('items'));

        return $items;
    }

    /** @return array<string, mixed> */
    private static function detalle(Plantilla $plantilla): array
    {
        return [
            ...self::presentar($plantilla),
            'items' => ItemDePlantilla::query()->where('plantilla_id', $plantilla->id)->whereNull('retirado_en')->orderBy('orden')->orderBy('id')
                ->get(['id', 'texto', 'obligatorio', 'exige_foto', 'peso'])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private static function presentar(Plantilla $plantilla): array
    {
        return $plantilla->only(['id', 'nombre', 'momento', 'activa']);
    }
}
