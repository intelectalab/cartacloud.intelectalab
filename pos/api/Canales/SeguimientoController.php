<?php

namespace Pos\Api\Canales;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Pos\Api\EnUtc;
use Pos\Application\Canales\AtenderPedido;
use Pos\Application\Canales\Fila;
use Pos\Application\Canales\Reservar;
use Pos\Domain\Canales\EstadoDePedido;
use Pos\Domain\Canales\EstadoDeReserva;
use Pos\Infrastructure\Canales\GrupoEnFila;
use Pos\Infrastructure\Canales\LineaDePedido;
use Pos\Infrastructure\Canales\PedidoEnLinea;
use Pos\Infrastructure\Configuracion\Ambiente;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Configuracion\Personalizacion;
use Pos\Infrastructure\Eventos\Reserva;
use Pos\Infrastructure\Permisos\Local;

final class SeguimientoController
{
    public function pedido(string $seguimiento): JsonResponse
    {
        return self::presentarPedido(self::pedidoDe($seguimiento));
    }

    public function cancelarPedido(string $seguimiento): JsonResponse
    {
        return self::presentarPedido(AtenderPedido::cancelarPorElCliente(self::pedidoDe($seguimiento)->id));
    }

    public function reserva(string $seguimiento): JsonResponse
    {
        return self::presentarReserva(self::reservaDe($seguimiento));
    }

    public function cancelarReserva(string $seguimiento): JsonResponse
    {
        return self::presentarReserva(Reservar::cambiar(self::reservaDe($seguimiento)->id, EstadoDeReserva::Cancelada, 'La canceló el cliente'));
    }

    public function fila(string $seguimiento): JsonResponse
    {
        return self::presentarFila(self::grupoDe($seguimiento));
    }

    public function salirDeLaFila(string $seguimiento): JsonResponse
    {
        return self::presentarFila(Fila::resolver(self::grupoDe($seguimiento)->id, 'cancelo'));
    }

    private static function pedidoDe(string $seguimiento): PedidoEnLinea
    {
        return PedidoEnLinea::query()->where('seguimiento', $seguimiento)->firstOrFail();
    }

    private static function reservaDe(string $seguimiento): Reserva
    {
        return Reserva::query()->where('seguimiento', $seguimiento)->firstOrFail();
    }

    private static function grupoDe(string $seguimiento): GrupoEnFila
    {
        return GrupoEnFila::query()->where('seguimiento', $seguimiento)->firstOrFail();
    }

    private static function presentarPedido(PedidoEnLinea $pedido): JsonResponse
    {
        return new JsonResponse([
            ...self::lugar($pedido->local_id),
            'codigo' => $pedido->codigo(), 'canal' => $pedido->canal->value, 'estado' => $pedido->estado->value,
            'mesa' => $pedido->mesa?->getAttribute('numero'), 'para_llevar' => $pedido->para_llevar, 'forma_de_pago' => $pedido->forma_de_pago,
            'consumo_cent' => $pedido->consumo_cent, 'bolsas' => $pedido->bolsas, 'icbper_cent' => $pedido->icbper_cent,
            'envio_cent' => $pedido->envio_cent, 'total_cent' => $pedido->total_cent,
            'motivo' => $pedido->estado === EstadoDePedido::Rechazado || $pedido->estado === EstadoDePedido::Cancelado ? $pedido->motivo : null,
            'puede_cancelar' => $pedido->estado === EstadoDePedido::PorConfirmar,
            'creado_en' => $pedido->creado_en->toIso8601ZuluString(), 'estado_desde' => $pedido->estado_desde->toIso8601ZuluString(),
            'lineas' => $pedido->lineas->map(fn (LineaDePedido $linea): array => [
                'nombre' => $linea->nombre, 'cantidad_mil' => $linea->cantidad_mil, 'total_cent' => $linea->total_cent, 'nota' => $linea->nota,
                'opciones' => array_column($linea->opciones, 'nombre'),
            ])->all(),
        ]);
    }

    private static function presentarReserva(Reserva $reserva): JsonResponse
    {
        $estado = EstadoDeReserva::from($reserva->estado);
        $inicio = Carbon::parse($reserva->getAttribute('inicio'));

        return new JsonResponse([
            ...self::lugar((int) $reserva->getAttribute('local_id')),
            'estado' => $estado->value, 'personas' => (int) $reserva->getAttribute('personas'), 'inicio' => EnUtc::de($reserva->getAttribute('inicio')),
            'ambiente' => Ambiente::query()->whereKey($reserva->ambiente_id)->value('nombre'),
            'puede_cancelar' => in_array(EstadoDeReserva::Cancelada, $estado->siguientes(), true) && $inicio->isFuture(),
            'mensaje' => $estado === EstadoDeReserva::Confirmada ? (Personalizacion::de('mensajes')['mensaje_reserva'] ?? null) : null,
            'motivo' => $estado === EstadoDeReserva::Cancelada ? $reserva->getAttribute('motivo') : null,
        ]);
    }

    private static function presentarFila(GrupoEnFila $grupo): JsonResponse
    {
        $lugar = $grupo->resultado === null ? Fila::lugarDe($grupo) : ['posicion' => null, 'estimado_min' => null];

        return new JsonResponse([
            ...self::lugar($grupo->local_id), 'personas' => $grupo->personas, ...$lugar,
            'avisado' => $grupo->avisado_en !== null, 'resultado' => $grupo->resultado,
        ]);
    }

    /** @return array{empresa: string, marca: object, local: array<string, mixed>} */
    private static function lugar(int $localId): array
    {
        $empresa = Empresa::actual();

        return [
            'empresa' => $empresa->nombre_comercial ?? $empresa->razon_social,
            'marca' => (object) Personalizacion::de('marca', 'colores', 'vocabulario'),
            'local' => Local::query()->findOrFail($localId)->only(['nombre', 'direccion']),
        ];
    }
}
