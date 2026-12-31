<?php

namespace Pos\Application\Clientes;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\PersonaActual;
use Illuminate\Support\Facades\DB;
use Pos\Application\Carta\Maestros;
use Pos\Infrastructure\Clientes\Cliente;
use Pos\Infrastructure\Clientes\MovimientoDeTarjeta;
use Pos\Infrastructure\Clientes\TarjetaDeRegalo;
use Pos\Infrastructure\Costeo\Calendario;

final class TarjetasDeRegalo
{
    private const string LETRAS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private const int LARGO = 16;

    public static function emitir(int $montoCent, ?string $venceEn, ?int $clienteId = null, ?string $operacionUuid = null): TarjetaDeRegalo
    {
        return DB::transaction(function () use ($montoCent, $venceEn, $clienteId, $operacionUuid): TarjetaDeRegalo {
            if ($operacionUuid !== null) {
                DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', [$operacionUuid]);
                $repetido = MovimientoDeTarjeta::query()->where('operacion_uuid', $operacionUuid)->first();
                if ($repetido !== null) {
                    return TarjetaDeRegalo::query()->findOrFail($repetido->tarjeta_id);
                }
            }
            if ($venceEn !== null && $venceEn <= now(Calendario::ZONA)->toDateString()) {
                throw Problema::de(CodigoDeError::DatosInvalidos, ['vence_en' => 'Elige una fecha posterior a hoy.']);
            }
            if ($clienteId !== null) {
                $cliente = Cliente::query()->lockForUpdate()->find($clienteId) ?? throw Problema::de(CodigoDeError::RelacionInvalida);
                if ($cliente->anonimizado_en !== null) {
                    throw ErrorDeClientes::Anonimizado->problema();
                }
            }
            $tarjeta = TarjetaDeRegalo::query()->create(['codigo' => self::codigoNuevo(), 'saldo_cent' => $montoCent, 'vence_en' => $venceEn, 'cliente_id' => $clienteId]);
            MovimientoDeTarjeta::query()->create(['tarjeta_id' => $tarjeta->id, 'tipo' => 'carga', 'monto_cent' => $montoCent, 'operacion_uuid' => $operacionUuid]);
            Maestros::anotar(AccionDeClientes::EmitirTarjeta, $tarjeta, ['monto_cent' => $montoCent, 'vence_en' => $venceEn]);

            return $tarjeta->refresh();
        });
    }

    public static function consumir(string $codigo, int $montoCent, string $operacionUuid, ?string $ventaPagoId = null, bool $verificar = false): MovimientoDeTarjeta
    {
        return DB::transaction(function () use ($codigo, $montoCent, $operacionUuid, $ventaPagoId, $verificar): MovimientoDeTarjeta {
            $tarjeta = TarjetaDeRegalo::query()->where('codigo', self::limpiar($codigo))->lockForUpdate()->first()
                ?? throw ErrorDeClientes::TarjetaNoDisponible->problema();
            $repetido = MovimientoDeTarjeta::query()->where('operacion_uuid', $operacionUuid)->first();
            if ($repetido !== null) {
                return $repetido->tarjeta_id === $tarjeta->id && $repetido->monto_cent === -$montoCent
                    ? $repetido
                    : throw Problema::de(CodigoDeError::ClaveReutilizada);
            }
            if (in_array($tarjeta->estado(), ['anulada', 'vencida'], true)) {
                throw ErrorDeClientes::TarjetaNoDisponible->problema();
            }
            if ($montoCent <= 0 || $montoCent > $tarjeta->saldo_cent) {
                throw ErrorDeClientes::SaldoInsuficiente->problema();
            }
            $tarjeta->update(['saldo_cent' => $tarjeta->saldo_cent - $montoCent]);

            return MovimientoDeTarjeta::query()->create([
                'tarjeta_id' => $tarjeta->id, 'tipo' => 'consumo', 'monto_cent' => -$montoCent,
                'operacion_uuid' => $operacionUuid, 'venta_pago_id' => $ventaPagoId, 'verificar' => $verificar,
            ])->refresh();
        });
    }

    public static function anular(int $id, string $motivo): TarjetaDeRegalo
    {
        return DB::transaction(function () use ($id, $motivo): TarjetaDeRegalo {
            $tarjeta = TarjetaDeRegalo::query()->lockForUpdate()->findOrFail($id);
            if ($tarjeta->anulada_en !== null) {
                return $tarjeta;
            }
            if (MovimientoDeTarjeta::query()->where('tarjeta_id', $id)->where('tipo', 'consumo')->exists()) {
                throw ErrorDeClientes::TarjetaConsumida->problema();
            }
            MovimientoDeTarjeta::query()->create(['tarjeta_id' => $id, 'tipo' => 'ajuste', 'monto_cent' => -$tarjeta->saldo_cent]);
            TarjetaDeRegalo::query()->whereKey($id)->update(['saldo_cent' => 0, 'anulada_en' => DB::raw('now()'), 'anulada_por' => PersonaActual::exigir(), 'anulada_motivo' => $motivo]);
            Maestros::anotar(AccionDeClientes::AnularTarjeta, $tarjeta, ['monto_cent' => $tarjeta->saldo_cent]);

            return $tarjeta->refresh();
        });
    }

    public static function buscar(string $codigo): TarjetaDeRegalo
    {
        return TarjetaDeRegalo::query()->where('codigo', self::limpiar($codigo))->first() ?? throw ErrorDeClientes::TarjetaNoDisponible->problema();
    }

    private static function limpiar(string $codigo): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $codigo));
    }

    private static function codigoNuevo(): string
    {
        return implode('', array_map(fn (): string => self::LETRAS[random_int(0, strlen(self::LETRAS) - 1)], range(1, self::LARGO)));
    }
}
