<?php

namespace Pos\Api\Carta;

use Core\Api\CodigoDeError;
use Core\Api\Orden;
use Core\Api\Pagina;
use Core\Api\Problema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pos\Api\Busqueda;
use Pos\Api\Motivo;
use Pos\Application\Carta\AdministrarCarta;
use Pos\Application\Carta\Maestros;
use Pos\Infrastructure\Carta\Area;

final class AreasController
{
    public function listar(Request $peticion): JsonResponse
    {
        $consulta = Area::query()->when($peticion->filled('local_id'), fn ($areas) => $areas->where('local_id', $peticion->integer('local_id')));
        Busqueda::aplicar($peticion, $consulta, ['nombre']);

        return Pagina::de($peticion, $consulta, new Orden('areas-preparacion', ['nombre' => 'asc']), self::presentar(...));
    }

    public function ver(int $area): JsonResponse
    {
        return new JsonResponse(self::presentar(Area::query()->findOrFail($area)));
    }

    public function crear(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate([
            'local_id' => ['required', 'integer:strict'],
            'nombre' => ['required', 'string', 'max:120'],
            'umbral_alerta_seg' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:86400'],
            'umbral_critico_seg' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:86400'],
            'usa_pantalla' => ['sometimes', 'required', 'boolean'],
        ]);
        $datos += ['umbral_alerta_seg' => 600, 'umbral_critico_seg' => 1200];

        return new JsonResponse(self::presentar(Maestros::crear(new Area($datos), self::comprobar(...))), 201);
    }

    public function editar(Request $peticion, int $area): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:120'],
            'umbral_alerta_seg' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:86400'],
            'umbral_critico_seg' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:86400'],
            'usa_pantalla' => ['sometimes', 'required', 'boolean'],
        ]);

        return new JsonResponse(self::presentar(Maestros::editar(Area::class, $area, $datos, self::comprobar(...))));
    }

    public function archivar(Request $peticion, int $area): Response
    {
        AdministrarCarta::archivarArea($area, Motivo::de($peticion));

        return response()->noContent();
    }

    public function reactivar(int $area): Response
    {
        Maestros::reactivar(Area::class, $area, 'activa');

        return response()->noContent();
    }

    private static function comprobar(Area $area): void
    {
        if ($area->umbral_critico_seg <= $area->umbral_alerta_seg) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['umbral_critico_seg' => 'El tiempo crítico debe ser mayor que el de aviso.']);
        }
    }

    /** @return array<string, mixed> */
    private static function presentar(Area $area): array
    {
        return $area->makeHidden('tenant_id')->attributesToArray();
    }
}
