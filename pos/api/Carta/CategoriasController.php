<?php

namespace Pos\Api\Carta;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pos\Api\Busqueda;
use Pos\Api\Motivo;
use Pos\Application\Carta\AdministrarCarta;
use Pos\Application\Carta\Maestros;
use Pos\Infrastructure\Carta\Categoria;

final class CategoriasController
{
    public function listar(Request $peticion): JsonResponse
    {
        $consulta = Categoria::query();
        Busqueda::aplicar($peticion, $consulta, ['nombre']);

        return Pagina::de($peticion, $consulta, new Orden('categorias', ['orden' => 'asc', 'nombre' => 'asc']), self::presentar(...));
    }

    public function ver(int $categoria): JsonResponse
    {
        return new JsonResponse(self::presentar(Categoria::query()->findOrFail($categoria)));
    }

    public function crear(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'orden' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:100000'],
        ]);

        return new JsonResponse(self::presentar(Maestros::crear(new Categoria($datos))), 201);
    }

    public function editar(Request $peticion, int $categoria): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:120'],
            'orden' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:100000'],
        ]);

        return new JsonResponse(self::presentar(Maestros::editar(Categoria::class, $categoria, $datos)));
    }

    public function archivar(Request $peticion, int $categoria): Response
    {
        AdministrarCarta::archivarCategoria($categoria, Motivo::de($peticion));

        return response()->noContent();
    }

    public function reactivar(int $categoria): Response
    {
        Maestros::reactivar(Categoria::class, $categoria, 'activa');

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private static function presentar(Categoria $categoria): array
    {
        return $categoria->makeHidden('tenant_id')->attributesToArray();
    }
}
