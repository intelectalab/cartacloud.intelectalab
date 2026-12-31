<?php

namespace Core\Auth\Acceso;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final readonly class AccesoController
{
    public function __construct(private Sesiones $sesiones, private SegundoFactor $segundoFactor) {}

    public function entrar(Request $peticion): JsonResponse
    {
        $peticion->validate(['correo' => ['required', 'string', 'max:254'], 'contrasena' => ['required', 'string', 'max:200'], 'codigo' => ['nullable', 'string', 'max:10']]);

        return new JsonResponse($this->sesiones->entrar(
            $peticion->string('correo')->value(),
            $peticion->string('contrasena')->value(),
            $peticion->filled('codigo') ? $peticion->string('codigo')->value() : null,
            (string) $peticion->ip(),
        ), 201);
    }

    public function salir(Request $peticion): Response
    {
        $this->sesiones->salir((string) $peticion->bearerToken());

        return response()->noContent();
    }

    public function crearContrasena(Request $peticion): Response
    {
        $peticion->validate(['enlace' => ['required', 'string', 'max:100'], 'contrasena' => ['required', 'string', 'min:10', 'max:72']]);
        (new Intentos('enlace', (string) $peticion->ip()))->contar();
        Accesos::crearContrasena($peticion->string('enlace')->value(), $peticion->string('contrasena')->value());

        return response()->noContent();
    }

    public function prepararSegundoFactor(): JsonResponse
    {
        return new JsonResponse($this->segundoFactor->preparar());
    }

    public function confirmarSegundoFactor(Request $peticion): Response
    {
        $peticion->validate(['codigo' => ['required', 'string', 'max:10']]);
        $this->segundoFactor->confirmar($peticion->string('codigo')->value());

        return response()->noContent();
    }

    public function quitarSegundoFactor(Request $peticion): Response
    {
        $peticion->validate(['contrasena' => ['required', 'string', 'max:200']]);
        $this->segundoFactor->quitar($peticion->string('contrasena')->value(), (string) $peticion->ip());

        return response()->noContent();
    }
}
