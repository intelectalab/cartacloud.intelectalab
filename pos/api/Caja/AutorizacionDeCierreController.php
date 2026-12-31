<?php

namespace Pos\Api\Caja;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Application\Caja\AutorizarCierre;
use Pos\Infrastructure\Autorizaciones\Autorizacion;

final readonly class AutorizacionDeCierreController
{
    public function __construct(private AutorizarCierre $autorizar) {}

    public function desdeSuDispositivo(Request $peticion, string $turno): JsonResponse
    {
        $peticion->validate(['solicitado_por' => ['required', 'integer:strict', 'min:1']]);

        return self::presentar($this->autorizar->desdeSuDispositivo($turno, $peticion->integer('solicitado_por')));
    }

    public function conPin(Request $peticion, string $turno): JsonResponse
    {
        $peticion->validate([
            'id' => ['required', 'uuid'],
            'usuario' => ['required', 'string', 'max:40'],
            'pin' => ['required', 'string', 'max:6'],
        ]);

        return self::presentar($this->autorizar->conPin(
            $turno,
            $peticion->string('id')->lower()->value(),
            $peticion->string('usuario')->value(),
            $peticion->string('pin')->value(),
        ));
    }

    private static function presentar(Autorizacion $autorizacion): JsonResponse
    {
        return new JsonResponse([
            'id' => $autorizacion->id,
            'capacidad' => $autorizacion->capacidad->value,
            'solicitado_por' => $autorizacion->solicitado_por,
            'autorizado_por' => $autorizacion->autorizado_por,
            'via' => $autorizacion->via->value,
            'ocurrido_en' => $autorizacion->ocurrido_en->toIso8601ZuluString(),
        ], 201);
    }
}
