<?php

namespace Pos\Api\Comercial;

use Carbon\CarbonImmutable;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Pos\Api\Canales\Fechas;
use Pos\Api\Rangos;
use Pos\Application\Comercial\AdministrarPuntos;
use Pos\Domain\Comercial\TratamientoDelCanje;
use Pos\Infrastructure\Clientes\Cliente;
use Pos\Infrastructure\Comercial\MovimientoDePuntos;
use Pos\Infrastructure\Comercial\ProgramaDePuntos;

final class PuntosController
{
    private const int MOVIMIENTOS_VISIBLES = 50;

    private const int DIAS_DE_AVISO = 30;

    public function programa(): JsonResponse
    {
        return new JsonResponse(self::presentar(ProgramaDePuntos::query()->first()));
    }

    public function configurar(Request $peticion): JsonResponse
    {
        return new JsonResponse(self::presentar(AdministrarPuntos::configurar($peticion->validate([
            'activo' => ['required', 'boolean'],
            'cent_por_punto' => ['required', 'integer:strict', 'min:1', 'max:100000000'],
            'valor_punto_cent' => ['required', 'integer:strict', 'min:1', 'max:1000000'],
            'vence_meses' => ['nullable', 'integer:strict', 'min:1', 'max:120'],
            'canje' => ['nullable', Rule::in([TratamientoDelCanje::Descuento->value])],
        ]))));
    }

    public function delCliente(Request $peticion, int $cliente): JsonResponse
    {
        Fechas::revisar($peticion);
        $ficha = Cliente::query()->findOrFail($cliente);
        $movimientos = MovimientoDePuntos::query()->where('cliente_id', $ficha->id);
        Rangos::deFecha($peticion, $movimientos, 'desde', 'hasta', "(creado_en at time zone 'America/Lima')::date");
        $programa = AdministrarPuntos::vigente();
        $saldo = AdministrarPuntos::saldo($ficha->id);
        $limite = $programa?->vence_meses === null ? null : CarbonImmutable::now()->subMonthsNoOverflow($programa->vence_meses)->addDays(self::DIAS_DE_AVISO);

        return new JsonResponse([
            'cliente_id' => $ficha->id,
            'programa_activo' => $programa !== null,
            'saldo' => $saldo,
            'valor_cent' => $programa === null ? 0 : max(0, $saldo) * $programa->valor_punto_cent,
            'vencen_pronto' => $programa === null || $limite === null ? 0 : AdministrarPuntos::porVencer($ficha->id, $programa, $limite),
            'canje' => $programa?->canje,
            'movimientos' => $movimientos->orderByDesc('id')->limit(self::MOVIMIENTOS_VISIBLES)->get()
                ->map(fn (MovimientoDePuntos $movimiento): array => [
                    ...$movimiento->only(['id', 'puntos', 'motivo', 'monto_cent', 'nota', 'venta_id']), 'creado_en' => $movimiento->creado_en->toIso8601ZuluString(),
                ])->all(),
        ]);
    }

    public function ajustar(Request $peticion, int $cliente): JsonResponse
    {
        $peticion->validate(['puntos' => ['required', 'integer:strict', 'min:-1000000', 'max:1000000'], 'nota' => ['required', 'string', 'max:200']]);
        if ($peticion->integer('puntos') === 0) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['puntos' => 'Escribe cuántos puntos sumas o quitas.']);
        }
        AdministrarPuntos::ajustar($cliente, $peticion->integer('puntos'), $peticion->string('nota')->value());

        return $this->delCliente($peticion, $cliente)->setStatusCode(201);
    }

    /** @return array<string, mixed> */
    private static function presentar(?ProgramaDePuntos $programa): array
    {
        return $programa?->only(['activo', 'cent_por_punto', 'valor_punto_cent', 'vence_meses', 'canje'])
            ?? ['activo' => false, 'cent_por_punto' => null, 'valor_punto_cent' => null, 'vence_meses' => null, 'canje' => null];
    }
}
