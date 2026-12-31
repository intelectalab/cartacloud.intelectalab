<?php

namespace Pos\Api\Canales;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pos\Api\Busqueda;
use Pos\Api\Motivo;
use Pos\Application\Carta\Maestros;
use Pos\Infrastructure\Canales\ZonaDeReparto;

final class ZonasController
{
    public function listar(Request $peticion): JsonResponse
    {
        $peticion->validate(['activa' => ['nullable', 'in:true,false']]);
        $consulta = ZonaDeReparto::query()->when($peticion->filled('local_id'), fn ($zonas) => $zonas->where('local_id', $peticion->integer('local_id')))
            ->when($peticion->filled('activa'), fn ($zonas) => $zonas->where('activa', $peticion->boolean('activa')));
        Busqueda::aplicar($peticion, $consulta, ['nombre']);

        return Pagina::de($peticion, $consulta, new Orden('zonas-reparto', ['nombre' => 'asc']), self::presentar(...));
    }

    public function ver(int $zona): JsonResponse
    {
        return new JsonResponse(self::presentar(ZonaDeReparto::query()->findOrFail($zona)));
    }

    public function crear(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate([
            'local_id' => ['required', 'integer:strict'],
            'nombre' => ['required', 'string', 'max:80'],
            'costo_cent' => ['required', 'integer:strict', 'min:0', 'max:1000000'],
        ]);

        return new JsonResponse(self::presentar(Maestros::crear(new ZonaDeReparto($datos))), 201);
    }

    public function editar(Request $peticion, int $zona): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:80'],
            'costo_cent' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:1000000'],
        ]);

        return new JsonResponse(self::presentar(Maestros::editar(ZonaDeReparto::class, $zona, $datos)));
    }

    public function archivar(Request $peticion, int $zona): Response
    {
        Maestros::archivar(ZonaDeReparto::class, $zona, Motivo::de($peticion), 'activa');

        return response()->noContent();
    }

    public function reactivar(int $zona): Response
    {
        Maestros::reactivar(ZonaDeReparto::class, $zona, 'activa');

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private static function presentar(ZonaDeReparto $zona): array
    {
        return $zona->only(['id', 'local_id', 'nombre', 'costo_cent', 'activa']);
    }
}
