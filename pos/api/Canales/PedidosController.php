<?php

namespace Pos\Api\Canales;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Pos\Api\Busqueda;
use Pos\Api\Rangos;
use Pos\Application\Canales\AtenderPedido;
use Pos\Domain\Canales\CanalPropio;
use Pos\Domain\Canales\EstadoDePedido;
use Pos\Infrastructure\Canales\LineaDePedido;
use Pos\Infrastructure\Canales\PedidoEnLinea;
use Pos\Infrastructure\Permisos\Persona;

final class PedidosController
{
    private const array CAMPOS = [
        'id', 'local_id', 'dia_operativo', 'mesa_id', 'nombre', 'telefono', 'zona_nombre', 'direccion', 'referencia', 'nota', 'para_llevar',
        'forma_de_pago', 'bolsas', 'consumo_cent', 'icbper_cent', 'envio_cent', 'total_cent', 'repartidor_id', 'venta_id', 'motivo',
    ];

    public function listar(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'abiertos' => ['nullable', 'in:0,1'], 'estado' => ['nullable', Rule::enum(EstadoDePedido::class)], 'canal' => ['nullable', Rule::enum(CanalPropio::class)],
            'zona_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'], 'repartidor_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
        ]);
        Fechas::revisar($peticion);
        $consulta = PedidoEnLinea::query()->where('local_id', $peticion->integer('local_id'))->with(['mesa', 'repartidor', 'lineas'])
            ->when($peticion->boolean('abiertos'), fn ($pedidos) => $pedidos->whereIn('estado', EstadoDePedido::abiertos()));
        Rangos::iguales($peticion, $consulta, ['estado', 'canal', 'zona_id', 'repartidor_id']);
        Rangos::deFecha($peticion, $consulta, 'desde', 'hasta', 'dia_operativo');
        Busqueda::aplicar($peticion, $consulta, ['nombre', 'telefono', 'direccion']);

        return Pagina::de($peticion, $consulta, new Orden('pedidos-en-linea', ['creado_en' => 'desc']), self::presentar(...));
    }

    public function repartidores(Request $peticion): JsonResponse
    {
        return new JsonResponse(['datos' => AtenderPedido::repartidores($peticion->integer('local_id'))->orderBy('nombre')->orderBy('id')->get()
            ->map(fn (Persona $persona): array => ['id' => $persona->id, 'nombre' => $persona->nombre, 'puesto' => $persona->puesto])->all()]);
    }

    public function ver(string $pedido): JsonResponse
    {
        return new JsonResponse(self::presentar(PedidoEnLinea::query()->findOrFail($pedido)));
    }

    public function cambiarEstado(Request $peticion, string $pedido): JsonResponse
    {
        $peticion->validate([
            'estado' => ['required', 'in:recibido,en_cocina,listo,en_camino,entregado,rechazado,cancelado'],
            'motivo' => ['nullable', 'required_if:estado,rechazado,cancelado', 'string', 'max:200'],
        ]);

        return new JsonResponse(self::presentar(AtenderPedido::cambiar(
            $pedido, EstadoDePedido::from($peticion->string('estado')->value()), $peticion->string('motivo')->value() ?: null,
        )));
    }

    public function asignarRepartidor(Request $peticion, string $pedido): JsonResponse
    {
        $peticion->validate(['repartidor_id' => ['required', 'integer:strict']]);

        return new JsonResponse(self::presentar(AtenderPedido::asignar($pedido, $peticion->integer('repartidor_id'))));
    }

    public function enlazarVenta(Request $peticion, string $pedido): JsonResponse
    {
        $peticion->validate(['venta_id' => ['required', 'uuid']]);

        return new JsonResponse(self::presentar(AtenderPedido::enlazarVenta($pedido, $peticion->string('venta_id')->value())));
    }

    /** @return array<string, mixed> */
    private static function presentar(PedidoEnLinea $pedido): array
    {
        return [
            ...$pedido->only(self::CAMPOS),
            'codigo' => $pedido->codigo(), 'canal' => $pedido->canal->value, 'estado' => $pedido->estado->value,
            'puede_pasar_a' => array_column($pedido->estado->siguientes($pedido->canal), 'value'),
            'mesa' => $pedido->mesa?->getAttribute('numero'), 'repartidor' => $pedido->repartidor?->nombre,
            'creado_en' => $pedido->creado_en->toIso8601ZuluString(), 'estado_desde' => $pedido->estado_desde->toIso8601ZuluString(),
            'enlace' => config()->string('canales.direccion_publica')."/pedido/$pedido->seguimiento",
            'lineas' => $pedido->lineas->map(fn (LineaDePedido $linea): array => $linea->only([
                'id', 'producto_id', 'nombre', 'cantidad_mil', 'precio_unit_cent', 'afectacion_igv', 'tasa_bp', 'igv_cent', 'total_cent', 'opciones', 'nota',
            ]))->all(),
        ];
    }
}
