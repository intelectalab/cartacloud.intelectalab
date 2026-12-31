<?php

namespace Pos\Api\Configuracion;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pos\Api\Busqueda;
use Pos\Api\Motivo;
use Pos\Application\Carta\Maestros;
use Pos\Application\Configuracion\AdministrarLocales;
use Pos\Infrastructure\Configuracion\Ambiente;

final class AmbientesController
{
    public function listar(Request $peticion): JsonResponse
    {
        $consulta = Ambiente::query()->when($peticion->filled('local_id'), fn ($filas) => $filas->where('local_id', $peticion->integer('local_id')));
        Busqueda::aplicar($peticion, $consulta, ['nombre']);

        return Pagina::de($peticion, $consulta, new Orden('ambientes', ['nombre' => 'asc']), self::presentar(...));
    }

    public function ver(int $ambiente): JsonResponse
    {
        return new JsonResponse(self::presentar(Ambiente::query()->findOrFail($ambiente)));
    }

    public function crear(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate([
            'local_id' => ['required', 'integer:strict'],
            'nombre' => ['required', 'string', 'max:120'],
            'caja_id' => ['required', 'integer:strict'],
        ]);

        return new JsonResponse(self::presentar(Maestros::crear(new Ambiente($datos), AdministrarLocales::comprobarAmbiente(...))), 201);
    }

    public function editar(Request $peticion, int $ambiente): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:120'],
            'caja_id' => ['sometimes', 'required', 'integer:strict'],
        ]);

        return new JsonResponse(self::presentar(Maestros::editar(Ambiente::class, $ambiente, $datos, AdministrarLocales::comprobarAmbiente(...))));
    }

    public function archivar(Request $peticion, int $ambiente): Response
    {
        AdministrarLocales::archivarAmbiente($ambiente, Motivo::de($peticion));

        return response()->noContent();
    }

    public function reactivar(int $ambiente): Response
    {
        Maestros::reactivar(Ambiente::class, $ambiente, 'activo', AdministrarLocales::comprobarAmbiente(...));

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private static function presentar(Ambiente $ambiente): array
    {
        return $ambiente->makeHidden('tenant_id')->attributesToArray();
    }
}
