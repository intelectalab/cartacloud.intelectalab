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
use Pos\Infrastructure\Carta\GrupoDeModificadores;
use Pos\Infrastructure\Carta\Modificador;

final class ModificadoresController
{
    public function listar(Request $peticion): JsonResponse
    {
        $consulta = GrupoDeModificadores::query()->with('modificadores');
        Busqueda::aplicar($peticion, $consulta, ['nombre']);

        return Pagina::de($peticion, $consulta, new Orden('modificador-grupos', ['nombre' => 'asc']), self::presentar(...));
    }

    public function ver(int $grupo): JsonResponse
    {
        return new JsonResponse(self::presentar(GrupoDeModificadores::query()->with('modificadores')->findOrFail($grupo)));
    }

    public function crear(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'minimo' => ['required', 'integer:strict', 'min:0', 'max:50'],
            'maximo' => ['required', 'integer:strict', 'min:1', 'max:50'],
            'modificadores' => ['required', 'array', 'max:50'],
            'modificadores.*.nombre' => ['required', 'string', 'max:120'],
            'modificadores.*.precio_cent' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:100000000'],
        ]);
        $opciones = array_values($datos['modificadores']);
        unset($datos['modificadores']);

        return $this->ver(AdministrarCarta::crearGrupo($datos, $opciones)->id)->setStatusCode(201);
    }

    public function editar(Request $peticion, int $grupo): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:120'],
            'minimo' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:50'],
            'maximo' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:50'],
        ]);
        AdministrarCarta::editarGrupo($grupo, $datos);

        return $this->ver($grupo);
    }

    public function archivar(Request $peticion, int $grupo): Response
    {
        AdministrarCarta::archivarGrupo($grupo, Motivo::de($peticion));

        return response()->noContent();
    }

    public function reactivar(int $grupo): Response
    {
        Maestros::reactivar(GrupoDeModificadores::class, $grupo, 'activo');

        return response()->noContent();
    }

    public function crearOpcion(Request $peticion, int $grupo): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'precio_cent' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:100000000'],
        ]);

        return new JsonResponse(self::presentarOpcion(AdministrarCarta::crearOpcion($grupo, $datos)), 201);
    }

    public function editarOpcion(Request $peticion, int $modificador): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:120'],
            'precio_cent' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:100000000'],
        ]);

        return new JsonResponse(self::presentarOpcion(Maestros::editar(Modificador::class, $modificador, $datos)));
    }

    public function archivarOpcion(Request $peticion, int $modificador): Response
    {
        AdministrarCarta::archivarOpcion($modificador, Motivo::de($peticion));

        return response()->noContent();
    }

    public function reactivarOpcion(int $modificador): Response
    {
        Maestros::reactivar(Modificador::class, $modificador, 'activo');

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private static function presentar(GrupoDeModificadores $grupo): array
    {
        return [
            ...$grupo->makeHidden('tenant_id')->attributesToArray(),
            'modificadores' => $grupo->modificadores->map(self::presentarOpcion(...))->all(),
        ];
    }

    /** @return array<string, mixed> */
    private static function presentarOpcion(Modificador $opcion): array
    {
        return $opcion->makeHidden('tenant_id')->attributesToArray();
    }
}
