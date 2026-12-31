<?php

namespace Pos\Application\Canales;

use Closure;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Canales\CanalPropio;
use Pos\Domain\Canales\EstadoDePedido;
use Pos\Infrastructure\Canales\PedidoEnLinea;
use Pos\Infrastructure\Permisos\Persona;
use Pos\Infrastructure\Sincronizacion\VentaRecibida;

final class AtenderPedido
{
    private const array ESTADOS_DEL_REPARTO = [
        'recibido' => 'recibido', 'en_cocina' => 'en_cocina', 'listo' => 'en_cocina', 'en_camino' => 'en_camino', 'entregado' => 'entregado', 'cancelado' => 'cancelado',
    ];

    public static function cambiar(string $pedidoId, EstadoDePedido $nuevo, ?string $motivo): PedidoEnLinea
    {
        return self::conPedido($pedidoId, function (PedidoEnLinea $pedido) use ($nuevo, $motivo): void {
            if (! in_array($nuevo, $pedido->estado->siguientes($pedido->canal), true)) {
                throw ErrorDeCanales::CambioNoPermitido->problema(['estado' => $pedido->estado->value]);
            }
            if ($nuevo->pideMotivo() && blank($motivo)) {
                throw Problema::de(CodigoDeError::DatosInvalidos, ['motivo' => 'Escribe el motivo.']);
            }
            if ($nuevo === EstadoDePedido::EnCamino && $pedido->repartidor_id === null) {
                throw ErrorDeCanales::FaltaRepartidor->problema();
            }
            self::pasarA($pedido, $nuevo, $nuevo->pideMotivo() ? $motivo : null);
        });
    }

    public static function cancelarPorElCliente(string $pedidoId): PedidoEnLinea
    {
        return self::conPedido($pedidoId, function (PedidoEnLinea $pedido): void {
            if ($pedido->estado !== EstadoDePedido::PorConfirmar) {
                throw ErrorDeCanales::CambioNoPermitido->problema(['estado' => $pedido->estado->value]);
            }
            self::pasarA($pedido, EstadoDePedido::Cancelado, 'Lo canceló el cliente');
        });
    }

    public static function asignar(string $pedidoId, int $personaId): PedidoEnLinea
    {
        return self::conPedido($pedidoId, function (PedidoEnLinea $pedido) use ($personaId): void {
            if ($pedido->canal !== CanalPropio::Delivery || ! $pedido->estado->estaAbierto() || $pedido->estado === EstadoDePedido::PorConfirmar) {
                throw ErrorDeCanales::CambioNoPermitido->problema(['estado' => $pedido->estado->value]);
            }
            if (! self::repartidores($pedido->local_id)->whereKey($personaId)->exists()) {
                throw Problema::de(CodigoDeError::RelacionInvalida, ['repartidor_id' => 'Elige a una persona de este local.']);
            }
            $pedido->update(['repartidor_id' => $personaId]);
            self::alReparto($pedido, ['repartidor_id' => $personaId]);
            Bitacora::registrar(AccionDeCanales::AsignarRepartidor, 'pedido_en_linea', $pedido->id, ['repartidor_id' => $personaId], $pedido->local_id);
        });
    }

    public static function enlazarVenta(string $pedidoId, string $ventaId): PedidoEnLinea
    {
        return self::conPedido($pedidoId, function (PedidoEnLinea $pedido) use ($ventaId): void {
            if ($pedido->venta_id === $ventaId) {
                return;
            }
            if ($pedido->venta_id !== null) {
                throw ErrorDeCanales::YaCobrado->problema();
            }
            $venta = VentaRecibida::query()->where('local_id', $pedido->local_id)->where('estado', 'cobrada')->find($ventaId);
            if ($venta === null) {
                throw ErrorDeCanales::VentaNoCorresponde->problema();
            }
            if ($pedido->estado->pideMotivo()) {
                throw ErrorDeCanales::CambioNoPermitido->problema(['estado' => $pedido->estado->value]);
            }
            $pedido->update(['venta_id' => $venta->id, 'venta_dia_operativo' => $venta->dia_operativo]);
            if ($pedido->canal === CanalPropio::Delivery) {
                DB::table('pedido_delivery')->insert([
                    'id' => $pedido->id, 'tenant_id' => Tenancy::actual(), 'venta_id' => $venta->id, 'dia_operativo' => $venta->dia_operativo,
                    'zona_id' => $pedido->zona_id, 'direccion' => $pedido->direccion, 'referencia' => $pedido->referencia, 'telefono' => $pedido->telefono,
                    'repartidor_id' => $pedido->repartidor_id, 'estado' => self::ESTADOS_DEL_REPARTO[$pedido->estado->value] ?? 'recibido',
                ]);
            }
            Bitacora::registrar(AccionDeCanales::CobrarPedido, 'pedido_en_linea', $pedido->id, ['venta_id' => $venta->id], $pedido->local_id);
        });
    }

    /** @return Builder<Persona> */
    public static function repartidores(int $localId): Builder
    {
        return Persona::query()->where('activo', true)
            ->whereHas('asignaciones', fn ($asignadas) => $asignadas->where(fn ($lugar) => $lugar->whereNull('local_id')->orWhere('local_id', $localId)));
    }

    private static function pasarA(PedidoEnLinea $pedido, EstadoDePedido $nuevo, ?string $motivo): void
    {
        $anterior = $pedido->estado;
        PedidoEnLinea::query()->whereKey($pedido->id)->toBase()->update(['estado' => $nuevo->value, 'motivo' => $motivo, 'estado_desde' => DB::raw('now()')]);
        self::alReparto($pedido, ['estado' => self::ESTADOS_DEL_REPARTO[$nuevo->value] ?? 'cancelado']);
        Bitacora::registrar(AccionDeCanales::CambiarPedido, 'pedido_en_linea', $pedido->id, array_filter([
            'antes' => $anterior->value, 'despues' => $nuevo->value, 'motivo' => $motivo,
        ]), $pedido->local_id);
    }

    /** @param  array<string, mixed>  $cambios */
    private static function alReparto(PedidoEnLinea $pedido, array $cambios): void
    {
        if ($pedido->canal === CanalPropio::Delivery && $pedido->venta_id !== null) {
            DB::table('pedido_delivery')->where('tenant_id', Tenancy::actual())->where('id', $pedido->id)->update($cambios);
        }
    }

    /** @param  Closure(PedidoEnLinea): void  $accion */
    private static function conPedido(string $pedidoId, Closure $accion): PedidoEnLinea
    {
        return DB::transaction(function () use ($pedidoId, $accion): PedidoEnLinea {
            $pedido = PedidoEnLinea::query()->lockForUpdate()->findOrFail($pedidoId);
            $accion($pedido);

            return $pedido->refresh();
        });
    }
}
