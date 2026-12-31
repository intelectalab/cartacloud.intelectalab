<?php

namespace Pos\Application\Comercial;

use Carbon\CarbonImmutable;
use Core\Auth\PersonaActual;
use Illuminate\Support\Facades\DB;
use Pos\Application\Carta\Maestros;
use Pos\Application\Clientes\ErrorDeClientes;
use Pos\Infrastructure\Clientes\Cliente;
use Pos\Infrastructure\Comercial\MovimientoDePuntos;
use Pos\Infrastructure\Comercial\ProgramaDePuntos;

final class AdministrarPuntos
{
    /** @param  array<string, mixed>  $datos */
    public static function configurar(array $datos): ProgramaDePuntos
    {
        return DB::transaction(function () use ($datos): ProgramaDePuntos {
            $programa = ProgramaDePuntos::query()->lockForUpdate()->first() ?? new ProgramaDePuntos;
            $antes = $programa->only(array_keys($datos));
            $programa->fill($datos)->save();
            Maestros::anotar(AccionComercial::ConfigurarPuntos, $programa, ['antes' => $antes, 'despues' => $datos]);

            return $programa->refresh();
        });
    }

    public static function vigente(): ?ProgramaDePuntos
    {
        return ProgramaDePuntos::query()->where('activo', true)->first();
    }

    public static function saldo(int $clienteId): int
    {
        return (int) MovimientoDePuntos::query()->where('cliente_id', $clienteId)->sum('puntos');
    }

    public static function ajustar(int $clienteId, int $puntos, string $nota): MovimientoDePuntos
    {
        return DB::transaction(function () use ($clienteId, $puntos, $nota): MovimientoDePuntos {
            $cliente = Cliente::query()->lockForUpdate()->findOrFail($clienteId);
            if ($cliente->anonimizado_en !== null) {
                throw ErrorDeClientes::Anonimizado->problema();
            }
            if (self::vigente() === null) {
                throw ErrorComercial::SinPrograma->problema();
            }
            if ($puntos < 0 && self::saldo($clienteId) + $puntos < 0) {
                throw ErrorComercial::PuntosInsuficientes->problema();
            }
            $movimiento = MovimientoDePuntos::query()->create(['cliente_id' => $clienteId, 'puntos' => $puntos, 'motivo' => 'ajuste', 'nota' => $nota, 'registrado_por' => PersonaActual::exigir()]);
            Maestros::anotar(AccionComercial::AjustarPuntos, $cliente, ['puntos' => $puntos, 'nota' => $nota]);

            return $movimiento->refresh();
        });
    }

    public static function porVencer(int $clienteId, ProgramaDePuntos $programa, CarbonImmutable $limite): int
    {
        if ($programa->vence_meses === null) {
            return 0;
        }
        $movimientos = MovimientoDePuntos::query()->where('cliente_id', $clienteId);
        $antiguos = (int) $movimientos->clone()->where('puntos', '>', 0)->where('creado_en', '<', $limite->utc()->format('Y-m-d H:i:sP'))->sum('puntos');
        $gastados = (int) $movimientos->clone()->where('puntos', '<', 0)->sum('puntos');

        return max(0, $antiguos + $gastados);
    }

    public static function vencer(CarbonImmutable $ahora): int
    {
        $programa = self::vigente();
        if ($programa?->vence_meses === null) {
            return 0;
        }
        $limite = $ahora->subMonthsNoOverflow($programa->vence_meses);
        $vencidos = 0;
        $clientes = MovimientoDePuntos::query()->where('puntos', '>', 0)->where('creado_en', '<', $limite->utc()->format('Y-m-d H:i:sP'))->distinct()->orderBy('cliente_id')->pluck('cliente_id');
        foreach ($clientes as $clienteId) {
            DB::transaction(function () use ($clienteId, $programa, $limite, &$vencidos): void {
                Cliente::query()->lockForUpdate()->findOrFail($clienteId);
                $puntos = self::porVencer((int) $clienteId, $programa, $limite);
                if ($puntos > 0) {
                    MovimientoDePuntos::query()->create(['cliente_id' => $clienteId, 'puntos' => -$puntos, 'motivo' => 'vencimiento']);
                    $vencidos += $puntos;
                }
            });
        }

        return $vencidos;
    }
}
