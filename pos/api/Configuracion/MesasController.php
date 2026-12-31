<?php

namespace Pos\Api\Configuracion;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pos\Api\Motivo;
use Pos\Application\Carta\Maestros;
use Pos\Application\Configuracion\AdministrarLocales;
use Pos\Infrastructure\Configuracion\Ambiente;
use Pos\Infrastructure\Configuracion\Mesa;

final class MesasController
{
    public function listar(Request $peticion): JsonResponse
    {
        $consulta = Mesa::query()->with('ambiente')->when($peticion->filled('local_id'), fn ($mesas) => $mesas->whereIn('ambiente_id', Ambiente::query()->select('id')->where('local_id', $peticion->integer('local_id'))));
        if (ctype_digit($peticion->string('q')->value())) {
            $consulta->where('numero', $peticion->integer('q'));
        }

        return Pagina::de($peticion, $consulta, new Orden('mesas', ['numero' => 'asc']), self::presentar(...));
    }

    public function ver(int $mesa): JsonResponse
    {
        return new JsonResponse(self::presentar(Mesa::query()->findOrFail($mesa)));
    }

    public function crear(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate([
            'ambiente_id' => ['required', 'integer:strict'],
            'numero' => ['required', 'integer:strict', 'min:1', 'max:9999'],
            'capacidad' => ['required', 'integer:strict', 'min:1', 'max:100'],
            'forma' => ['required', 'in:cuadrada,redonda,rectangular'],
        ]);

        return new JsonResponse(self::presentar(Maestros::crear(new Mesa($datos), AdministrarLocales::comprobarMesa(...))), 201);
    }

    public function editar(Request $peticion, int $mesa): JsonResponse
    {
        $datos = $peticion->validate([
            'ambiente_id' => ['sometimes', 'required', 'integer:strict'],
            'numero' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:9999'],
            'capacidad' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:100'],
            'forma' => ['sometimes', 'required', 'in:cuadrada,redonda,rectangular'],
        ]);

        return new JsonResponse(self::presentar(Maestros::editar(Mesa::class, $mesa, $datos, AdministrarLocales::comprobarMesa(...))));
    }

    public function archivar(Request $peticion, int $mesa): Response
    {
        AdministrarLocales::archivarMesa($mesa, Motivo::de($peticion));

        return response()->noContent();
    }

    public function reactivar(int $mesa): Response
    {
        Maestros::reactivar(Mesa::class, $mesa, 'activa', AdministrarLocales::comprobarMesa(...));

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private static function presentar(Mesa $mesa): array
    {
        return [...$mesa->only(['id', 'ambiente_id', 'numero', 'capacidad', 'forma', 'activa']), 'ambiente' => $mesa->ambiente->getAttribute('nombre')];
    }
}
