<?php

namespace Pos\Api\Clientes;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Api\Motivo;
use Pos\Application\Clientes\TarjetasDeRegalo;
use Pos\Infrastructure\Clientes\MovimientoDeTarjeta;
use Pos\Infrastructure\Clientes\PasivoDeTarjetas;
use Pos\Infrastructure\Clientes\TarjetaDeRegalo;

final class TarjetasDeRegaloController
{
    private const int CIFRAS_VISIBLES = 4;

    public function listar(Request $peticion): JsonResponse
    {
        return Pagina::de($peticion, TarjetaDeRegalo::query(), new Orden('tarjetas-regalo', ['id' => 'desc']), self::presentar(...));
    }

    public function ver(int $tarjeta): JsonResponse
    {
        return self::detalle(TarjetaDeRegalo::query()->findOrFail($tarjeta));
    }

    public function emitir(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'monto_cent' => ['required', 'integer:strict', 'min:100', 'max:100000000'],
            'vence_en' => ['nullable', 'date_format:Y-m-d'],
            'cliente_id' => ['nullable', 'integer:strict'],
        ]);

        return self::detalle(TarjetasDeRegalo::emitir(
            $peticion->integer('monto_cent'),
            $peticion->filled('vence_en') ? $peticion->string('vence_en')->value() : null,
            $peticion->filled('cliente_id') ? $peticion->integer('cliente_id') : null,
        ), 201);
    }

    public function anular(Request $peticion, int $tarjeta): JsonResponse
    {
        return self::detalle(TarjetasDeRegalo::anular($tarjeta, Motivo::de($peticion)));
    }

    public function consultar(Request $peticion): JsonResponse
    {
        $peticion->validate(['codigo' => ['required', 'string', 'max:40']]);
        $tarjeta = TarjetasDeRegalo::buscar($peticion->string('codigo')->value());

        return new JsonResponse(['saldo_cent' => $tarjeta->saldo_cent, 'vence_en' => $tarjeta->vence_en, 'estado' => $tarjeta->estado()]);
    }

    public function pasivo(): JsonResponse
    {
        return new JsonResponse(PasivoDeTarjetas::calcular());
    }

    private static function detalle(TarjetaDeRegalo $tarjeta, int $estado = 200): JsonResponse
    {
        return new JsonResponse([
            ...self::presentar($tarjeta),
            'codigo' => implode('-', str_split($tarjeta->codigo, self::CIFRAS_VISIBLES)),
            'movimientos' => MovimientoDeTarjeta::query()->where('tarjeta_id', $tarjeta->id)->orderBy('id')->get()
                ->map(fn (MovimientoDeTarjeta $uno): array => [
                    'id' => $uno->id,
                    'tipo' => $uno->tipo,
                    'monto_cent' => $uno->monto_cent,
                    'verificar' => $uno->verificar,
                    'creado_en' => $uno->creado_en->toIso8601String(),
                ])->all(),
        ], $estado);
    }

    /** @return array<string, mixed> */
    private static function presentar(TarjetaDeRegalo $tarjeta): array
    {
        return [
            'id' => $tarjeta->id,
            'terminacion' => substr($tarjeta->codigo, -self::CIFRAS_VISIBLES),
            'saldo_cent' => $tarjeta->saldo_cent,
            'vence_en' => $tarjeta->vence_en,
            'cliente_id' => $tarjeta->cliente_id,
            'creada_en' => $tarjeta->creada_en->toIso8601String(),
            'estado' => $tarjeta->estado(),
        ];
    }
}
