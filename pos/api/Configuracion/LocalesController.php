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
use Pos\Infrastructure\Permisos\Local;

final class LocalesController
{
    public function listar(Request $peticion): JsonResponse
    {
        $consulta = Local::query();
        Busqueda::aplicar($peticion, $consulta, ['nombre', 'direccion']);

        return Pagina::de($peticion, $consulta, new Orden('locales', ['nombre' => 'asc']), self::presentar(...));
    }

    public function ver(int $local): JsonResponse
    {
        return new JsonResponse(self::presentar(Local::query()->findOrFail($local)));
    }

    public function crear(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'tipo' => ['required', 'in:restaurante,mostrador,cocina_central'],
            'direccion' => ['required', 'string', 'max:200'],
            'ubigeo' => ['sometimes', 'nullable', 'digits:6'],
            'codigo_sunat' => ['required', 'digits:4'],
            'hora_corte' => ['required', 'date_format:H:i'],
        ]);

        return new JsonResponse(self::presentar(Maestros::crear(new Local($datos))), 201);
    }

    public function editar(Request $peticion, int $local): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:120'],
            'tipo' => ['sometimes', 'required', 'in:restaurante,mostrador,cocina_central'],
            'direccion' => ['sometimes', 'required', 'string', 'max:200'],
            'ubigeo' => ['sometimes', 'nullable', 'digits:6'],
            'codigo_sunat' => ['sometimes', 'required', 'digits:4'],
            'hora_corte' => ['sometimes', 'required', 'date_format:H:i'],
        ]);

        return new JsonResponse(self::presentar(Maestros::editar(Local::class, $local, $datos)));
    }

    public function archivar(Request $peticion, int $local): Response
    {
        AdministrarLocales::archivarLocal($local, Motivo::de($peticion));

        return response()->noContent();
    }

    public function reactivar(int $local): Response
    {
        Maestros::reactivar(Local::class, $local, 'activo');

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private static function presentar(Local $local): array
    {
        return [...$local->only(['id', 'nombre', 'tipo', 'direccion', 'ubigeo', 'codigo_sunat', 'activo']), 'hora_corte' => substr($local->hora_corte, 0, 5)];
    }
}
