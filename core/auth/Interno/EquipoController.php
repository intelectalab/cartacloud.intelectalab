<?php

namespace Core\Auth\Interno;

use Core\Auth\Acceso\Cuenta;
use Core\Notify\Correo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

final class EquipoController
{
    public function listar(): JsonResponse
    {
        $personas = Operador::query()->orderBy('nombre')->orderBy('id')->get();
        $cuentas = Cuenta::query()->findMany($personas->pluck('cuenta_id')->all())->keyBy('id');

        return new JsonResponse(['datos' => $personas->map(function (Operador $persona) use ($cuentas): array {
            $cuenta = $cuentas->get($persona->cuenta_id);

            return [
                'id' => $persona->id, 'nombre' => $persona->nombre, 'correo' => $cuenta?->correo,
                'estado' => match (true) {
                    $persona->suspendido_en !== null => 'suspendida',
                    $cuenta?->contrasena_hash === null => 'invitada',
                    default => 'activa',
                },
                'segundo_factor' => $cuenta?->segundo_factor_activo_en !== null,
                'suspendido_motivo' => $persona->suspendido_motivo,
                'es_propia' => $persona->id === EquipoInterno::id(),
                'creado_en' => Carbon::parse($persona->creado_en)->toIso8601ZuluString(),
            ];
        })->all()]);
    }

    public function invitar(Request $peticion): JsonResponse
    {
        $peticion->validate(['nombre' => ['required', 'string', 'max:120'], 'correo' => ['required', 'email', 'max:254']]);

        return self::enlace(AccesoInterno::invitar($peticion->string('nombre')->value(), $peticion->string('correo')->value()));
    }

    public function enlazar(int $operador): JsonResponse
    {
        $persona = Operador::query()->findOrFail($operador);

        return self::enlace(AccesoInterno::invitar($persona->nombre, Cuenta::query()->findOrFail($persona->cuenta_id)->correo));
    }

    public function suspender(Request $peticion, int $operador): Response
    {
        $peticion->validate(['motivo' => ['required', 'string', 'max:200']]);
        AccesoInterno::suspender($operador, $peticion->string('motivo')->value());

        return response()->noContent();
    }

    public function reactivar(int $operador): Response
    {
        AccesoInterno::reactivar($operador);

        return response()->noContent();
    }

    private static function enlace(string $token): JsonResponse
    {
        return new JsonResponse([
            'direccion' => config()->string('acceso.direccion_del_panel_interno')."/crear-contrasena#$token",
            'vence_en_horas' => config()->integer('acceso.horas_de_enlace'),
            'por_correo' => Correo::activo(),
        ], 201);
    }
}
