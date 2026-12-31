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
use Pos\Infrastructure\Configuracion\Caja;

final class CajasController
{
    public function listar(Request $peticion): JsonResponse
    {
        $consulta = Caja::query()->when($peticion->filled('local_id'), fn ($filas) => $filas->where('local_id', $peticion->integer('local_id')));
        Busqueda::aplicar($peticion, $consulta, ['nombre']);

        return Pagina::de($peticion, $consulta, new Orden('cajas', ['nombre' => 'asc']), self::presentar(...));
    }

    public function ver(int $caja): JsonResponse
    {
        return new JsonResponse(self::presentar(Caja::query()->findOrFail($caja)));
    }

    public function crear(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate([
            'local_id' => ['required', 'integer:strict'],
            'nombre' => ['required', 'string', 'max:120'],
        ]);

        return new JsonResponse(self::presentar(Maestros::crear(new Caja($datos), AdministrarLocales::comprobarCaja(...))), 201);
    }

    public function editar(Request $peticion, int $caja): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:120'],
        ]);

        return new JsonResponse(self::presentar(Maestros::editar(Caja::class, $caja, $datos, AdministrarLocales::comprobarCaja(...))));
    }

    public function archivar(Request $peticion, int $caja): Response
    {
        AdministrarLocales::archivarCaja($caja, Motivo::de($peticion));

        return response()->noContent();
    }

    public function reactivar(int $caja): Response
    {
        Maestros::reactivar(Caja::class, $caja, 'activa', AdministrarLocales::comprobarCaja(...));

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private static function presentar(Caja $caja): array
    {
        return $caja->makeHidden('tenant_id')->attributesToArray();
    }
}
