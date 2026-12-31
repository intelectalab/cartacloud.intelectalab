<?php

namespace Core\Auth\Interno;

use Core\Auth\Acceso\Cuenta;
use Core\Auth\Acceso\Intentos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class AccesoInternoController
{
    public function entrar(Request $peticion): JsonResponse
    {
        $peticion->validate(['correo' => ['required', 'string', 'max:254'], 'contrasena' => ['required', 'string', 'max:200']]);

        return new JsonResponse(AccesoInterno::entrar($peticion->string('correo')->value(), $peticion->string('contrasena')->value(), (string) $peticion->ip()), 201);
    }

    public function crearContrasena(Request $peticion): Response
    {
        $peticion->validate(['enlace' => ['required', 'string', 'max:100'], 'contrasena' => ['required', 'string', 'min:10', 'max:72']]);
        (new Intentos('enlace-interno', (string) $peticion->ip()))->contar();
        AccesoInterno::crearContrasena($peticion->string('enlace')->value(), $peticion->string('contrasena')->value());

        return response()->noContent();
    }

    public function ver(): JsonResponse
    {
        $operador = Operador::query()->findOrFail(EquipoInterno::exigir());

        return new JsonResponse(['id' => $operador->id, 'nombre' => $operador->nombre, 'correo' => Cuenta::query()->findOrFail($operador->cuenta_id)->correo]);
    }

    public function salir(Request $peticion): Response
    {
        AccesoInterno::salir((string) $peticion->bearerToken());

        return response()->noContent();
    }
}
