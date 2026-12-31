<?php

namespace Core\Auth\Interno;

use Core\Auth\Acceso\Cuenta;
use Core\Auth\Acceso\Intentos;
use Core\Auth\Acceso\SegundoFactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final readonly class AccesoInternoController
{
    public function __construct(private AccesoInterno $acceso, private SegundoFactor $segundoFactor) {}

    public function entrar(Request $peticion): JsonResponse
    {
        $peticion->validate(['correo' => ['required', 'string', 'max:254'], 'contrasena' => ['required', 'string', 'max:200'], 'codigo' => ['nullable', 'string', 'max:10']]);

        return new JsonResponse($this->acceso->entrar(
            $peticion->string('correo')->value(),
            $peticion->string('contrasena')->value(),
            $peticion->filled('codigo') ? $peticion->string('codigo')->value() : null,
            (string) $peticion->ip(),
        ), 201);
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
        $operador = self::operador();
        $cuenta = Cuenta::query()->findOrFail($operador->cuenta_id);

        return new JsonResponse([
            'id' => $operador->id, 'nombre' => $operador->nombre, 'correo' => $cuenta->correo,
            'segundo_factor' => $cuenta->segundo_factor_activo_en !== null,
            'exige_segundo_factor' => config()->boolean('acceso.segundo_factor_interno_obligatorio'),
        ]);
    }

    public function salir(Request $peticion): Response
    {
        AccesoInterno::salir((string) $peticion->bearerToken());

        return response()->noContent();
    }

    public function prepararSegundoFactor(): JsonResponse
    {
        return new JsonResponse($this->segundoFactor->preparar(self::cuenta()));
    }

    public function confirmarSegundoFactor(Request $peticion): Response
    {
        $peticion->validate(['codigo' => ['required', 'string', 'max:10']]);
        $this->segundoFactor->confirmar(self::cuenta(), $peticion->string('codigo')->value(), fn () => self::anotar(AccionDelEquipo::ActivarSegundoFactor));

        return response()->noContent();
    }

    public function quitarSegundoFactor(Request $peticion): Response
    {
        $peticion->validate(['contrasena' => ['required', 'string', 'max:200']]);
        $cuenta = self::cuenta();
        $this->segundoFactor->quitar(
            $cuenta,
            $peticion->string('contrasena')->value(),
            new Intentos("interno:$cuenta->correo", (string) $peticion->ip()),
            fn () => self::anotar(AccionDelEquipo::QuitarSegundoFactor),
        );

        return response()->noContent();
    }

    private static function operador(): Operador
    {
        return Operador::query()->findOrFail(EquipoInterno::exigir());
    }

    private static function cuenta(): Cuenta
    {
        return Cuenta::query()->findOrFail(self::operador()->cuenta_id);
    }

    private static function anotar(AccionDelEquipo $accion): void
    {
        RegistroDelEquipo::anotar($accion, 'operador:'.EquipoInterno::exigir());
    }
}
