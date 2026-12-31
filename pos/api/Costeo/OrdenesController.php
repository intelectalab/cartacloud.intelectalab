<?php

namespace Pos\Api\Costeo;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Pos\Api\EnUtc;
use Pos\Api\Motivo;
use Pos\Api\Rangos;
use Pos\Application\Costeo\AdministrarOrdenes;
use Pos\Application\Costeo\LineaPedida;
use Pos\Application\Costeo\OrdenPedida;
use Pos\Domain\Costeo\Costo;
use Pos\Domain\Costeo\EstadoDeOrden;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Costeo\Insumo;
use Pos\Infrastructure\Costeo\LineaDeOrden;
use Pos\Infrastructure\Costeo\OrdenDeCompra;
use Pos\Infrastructure\Costeo\OrdenesGuardadas;
use Pos\Infrastructure\Costeo\Recepcion;
use Pos\Infrastructure\Permisos\Persona;

final readonly class OrdenesController
{
    public function __construct(private AdministrarOrdenes $administrar, private OrdenesGuardadas $ordenes) {}

    public function listar(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'estado' => ['nullable', Rule::enum(EstadoDeOrden::class)],
            'por_recibir' => ['nullable', 'in:true,false'],
            'proveedor_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
            'entrega_desde' => ['nullable', 'date_format:Y-m-d'],
            'entrega_hasta' => ['nullable', 'date_format:Y-m-d'],
            'importe_desde' => ['nullable', 'regex:/^[0-9]{1,15}$/'],
            'importe_hasta' => ['nullable', 'regex:/^[0-9]{1,15}$/'],
        ]);
        $localId = $peticion->integer('local_id');
        $consulta = $this->ordenes->listado($localId)
            ->when($peticion->boolean('por_recibir'), fn (Builder $ordenes) => $ordenes->whereIn('estado', [EstadoDeOrden::Emitida->value, EstadoDeOrden::Parcial->value]));
        Rangos::iguales($peticion, $consulta, ['proveedor_id', 'estado']);
        Rangos::deFecha($peticion, $consulta, 'entrega_desde', 'entrega_hasta', 'entrega_en');
        Rangos::deImporte($peticion, $consulta, OrdenesGuardadas::TOTAL);
        Calendario::enPeriodo($consulta, 'creado_en', $localId, $peticion->input('desde'), $peticion->input('hasta'));

        return Pagina::de($peticion, $consulta, new Orden("ordenes-$localId", ['creado_en' => 'desc'], 'id'), self::presentar(...));
    }

    public function ver(int $orden): JsonResponse
    {
        return new JsonResponse($this->detalle($orden));
    }

    public function emitir(Request $peticion): JsonResponse
    {
        return new JsonResponse($this->detalle($this->administrar->emitir($peticion->integer('local_id'), self::leer($peticion))), 201);
    }

    public function editar(Request $peticion, int $orden): JsonResponse
    {
        $this->administrar->editar($orden, self::leer($peticion));

        return new JsonResponse($this->detalle($orden));
    }

    public function cancelar(Request $peticion, int $orden): Response
    {
        $this->administrar->cancelar($orden, Motivo::de($peticion));

        return response()->noContent();
    }

    private static function leer(Request $peticion): OrdenPedida
    {
        $peticion->validate([
            'proveedor_id' => ['required', 'integer:strict', 'min:1'],
            'entrega_en' => ['nullable', 'date_format:Y-m-d'],
            'nota' => ['nullable', 'string', 'max:500'],
            'lineas' => ['required', 'array', 'min:1', 'max:100'],
            'lineas.*.insumo_id' => ['required', 'integer:strict', 'min:1', 'distinct'],
            'lineas.*.cantidad_compra_mil' => ['required', 'integer:strict', 'min:1', 'max:1000000000'],
            'lineas.*.precio_unit_cent' => ['required', 'integer:strict', 'min:0', 'max:1000000000'],
        ]);
        $nota = trim($peticion->string('nota')->value());
        /** @var non-empty-list<LineaPedida> $lineas */
        $lineas = array_values($peticion->collect('lineas')->map(function (mixed $linea): LineaPedida {
            $datos = new Request((array) $linea);

            return new LineaPedida($datos->integer('insumo_id'), $datos->integer('cantidad_compra_mil'), $datos->integer('precio_unit_cent'));
        })->all());

        return new OrdenPedida(
            $peticion->integer('proveedor_id'),
            $peticion->filled('entrega_en') ? $peticion->string('entrega_en')->value() : null,
            $nota === '' ? null : $nota,
            $lineas,
        );
    }

    /** @return array<string, mixed> */
    private function detalle(int $id): array
    {
        $guardada = OrdenDeCompra::query()->findOrFail($id);
        $orden = $this->ordenes->listado($guardada->local_id)->findOrFail($id);
        $lineas = $this->ordenes->lineas($id);
        $recibido = $this->ordenes->recibido($id);
        $insumos = Insumo::query()->findMany([...$lineas->pluck('insumo_id')->all(), ...array_keys($recibido)])->keyBy('id');
        $pedidos = $lineas->pluck('insumo_id')->flip();
        $deInsumo = fn (int $insumoId): array => [
            'insumo_id' => $insumoId, 'nombre' => $insumos->get($insumoId)?->nombre, 'unidad_compra' => $insumos->get($insumoId)?->unidad_compra,
        ];

        return [
            ...self::presentar($orden),
            'local_id' => $orden->local_id,
            'nota' => $orden->nota,
            'pidio' => $orden->getAttribute('pidio'),
            'cancelado_por' => Persona::query()->whereKey($orden->cancelado_por)->value('nombre'),
            'cancelado_en' => EnUtc::de($orden->getRawOriginal('cancelado_en')),
            'cancelado_motivo' => $orden->cancelado_motivo,
            'lineas' => $lineas->map(fn (LineaDeOrden $linea): array => [
                ...$deInsumo($linea->insumo_id),
                'cantidad_compra_mil' => $linea->cantidad_compra_mil,
                'precio_unit_cent' => $linea->precio_unit_cent,
                'total_cent' => Costo::deCantidad($linea->cantidad_compra_mil, $linea->precio_unit_cent),
                'recibido_mil' => $recibido[$linea->insumo_id] ?? 0,
                'falta_mil' => max(0, $linea->cantidad_compra_mil - ($recibido[$linea->insumo_id] ?? 0)),
            ])->all(),
            'fuera_de_la_orden' => array_values(array_map(
                fn (int $insumoId): array => [...$deInsumo($insumoId), 'recibido_mil' => $recibido[$insumoId]],
                array_filter(array_keys($recibido), fn (int $insumoId): bool => ! $pedidos->has($insumoId)),
            )),
            'recepciones' => Recepcion::query()->where('orden_compra_id', $id)->orderBy('recibido_en')->orderBy('id')->get()
                ->map(fn (Recepcion $compra): array => [
                    ...$compra->only(['id', 'doc_proveedor', 'total_cent']), 'recibido_en' => EnUtc::de($compra->getRawOriginal('recibido_en')),
                ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private static function presentar(OrdenDeCompra $orden): array
    {
        return [
            ...$orden->only(['id', 'numero', 'proveedor_id', 'proveedor', 'entrega_en', 'total_cent']),
            'cantidad_de_insumos' => $orden->getAttribute('lineas'),
            'estado' => $orden->estado->value,
            'creado_en' => EnUtc::de($orden->getRawOriginal('creado_en')),
        ];
    }
}
