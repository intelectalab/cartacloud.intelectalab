<?php

namespace Pos\Api\Cadena;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pos\Api\Costeo\Nombres;
use Pos\Api\EnUtc;
use Pos\Api\Motivo;
use Pos\Application\Cadena\PedirACentral;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Cadena\LineaDePedido;
use Pos\Infrastructure\Cadena\Lote;
use Pos\Infrastructure\Cadena\PedidoCentral;
use Pos\Infrastructure\Costeo\Insumo;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Permisos\Persona;

final readonly class PedidosCentralController
{
    private const array QUIEN_LOS_VE = [Capacidad::InventarioMover, Capacidad::CocinaCentralGestionar];

    public function __construct(private PedirACentral $pedidos, private Alcance $alcance) {}

    public function centrales(): JsonResponse
    {
        return new JsonResponse(['datos' => Local::query()->where('tipo', 'cocina_central')->where('activo', true)->orderBy('nombre')->orderBy('id')->get(['id', 'nombre'])]);
    }

    public function listar(Request $peticion): JsonResponse
    {
        $locales = $this->alcance->locales($peticion, ...self::QUIEN_LOS_VE);
        $peticion->validate([
            'estado' => ['nullable', 'in:pedido,despachado,recibido,con_diferencia,anulado'],
            'central_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
        ]);
        $estado = $peticion->string('estado')->value();
        $consulta = self::consulta()->whereIn('local_origen_id', $locales)
            ->when($peticion->filled('central_id'), fn (Builder $pedidos) => $pedidos->where('central_id', $peticion->integer('central_id')))
            ->when($estado === 'anulado', fn (Builder $pedidos) => $pedidos->whereNotNull('anulado_en'))
            ->when($estado !== '' && $estado !== 'anulado', fn (Builder $pedidos) => $pedidos->where('estado', $estado)->whereNull('anulado_en'));
        Filtros::porDiaDelLocal($peticion, $consulta, 'pedido_en', 'local_origen_id');
        Filtros::porResponsable($peticion, $consulta, ['pedido_por', 'despachado_por', 'recibido_por']);
        self::buscar($peticion, $consulta);

        return Pagina::de($peticion, $consulta, new Orden('pedidos-central', ['pedido_en' => 'desc'], 'id'), self::presentar(...));
    }

    /** @param  Builder<PedidoCentral>  $consulta */
    private static function buscar(Request $peticion, Builder $consulta): void
    {
        $texto = trim($peticion->string('q')->value());
        if (preg_match('/^[1-9][0-9]{0,17}$/', $texto) === 1) {
            $consulta->whereKey((int) $texto);

            return;
        }
        $lineas = LineaDePedido::query()->select('pedido_id');
        Filtros::porTexto($peticion, $lineas, [], ['insumo_id' => Insumo::query()]);
        $nombrados = PedidoCentral::query()->select('id');
        Filtros::porTexto($peticion, $nombrados, [], ['local_origen_id' => Local::query(), 'central_id' => Local::query(), 'pedido_por' => Persona::query()]);
        if ($texto !== '') {
            $consulta->where(fn (Builder $grupo) => $grupo->whereIn('id', $lineas)->orWhereIn('id', $nombrados));
        }
    }

    public function ver(int $pedidoCentral): JsonResponse
    {
        $pedido = self::consulta()->findOrFail($pedidoCentral);
        $this->alcance->exigir($pedido->local_origen_id, ...self::QUIEN_LOS_VE);
        $conCostos = $this->alcance->tiene(Capacidad::RecetaVerCosto, $pedido->local_origen_id);
        $lineas = LineaDePedido::query()->where('pedido_id', $pedido->id)->orderBy('id')->get();
        $insumos = Insumo::query()->findMany($lineas->pluck('insumo_id'))->keyBy('id');
        $lotes = Lote::query()->whereKey($lineas->pluck('lote_id')->filter())->pluck('codigo_lote', 'id');

        return new JsonResponse([
            ...self::presentar($pedido),
            'nota' => $pedido->nota,
            'diferencia_nota' => $pedido->diferencia_nota,
            'anulado_motivo' => $pedido->anulado_motivo,
            'pidio' => $pedido->getAttribute('nombre_de_pedido_por'),
            'despacho' => $pedido->getAttribute('nombre_de_despachado_por'),
            'recibio' => $pedido->getAttribute('nombre_de_recibido_por'),
            'puede_recibir' => $this->alcance->tiene(Capacidad::InventarioMover, $pedido->local_origen_id),
            'lineas' => $lineas->map(fn (LineaDePedido $linea): array => [
                ...$linea->only(['id', 'insumo_id', 'pedido_mil', 'despachado_mil', 'recibido_mil', 'lote_id']),
                'insumo' => $insumos->get($linea->insumo_id)?->nombre,
                'unidad_consumo' => $insumos->get($linea->insumo_id)?->unidad_consumo,
                'es_preparacion' => $insumos->get($linea->insumo_id)?->es_preparacion,
                'lote' => $linea->lote_id === null ? null : $lotes->get($linea->lote_id),
                'costo_unit_mc' => $conCostos ? $linea->costo_unit_mc : null,
            ])->all(),
        ]);
    }

    public function pedir(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'central_id' => ['required', 'integer:strict', 'min:1'],
            'nota' => ['nullable', 'string', 'max:500'],
            'lineas' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'lineas.*.insumo_id' => ['required', 'integer:strict', 'min:1', 'distinct'],
            'lineas.*.pedido_mil' => ['required', 'integer:strict', 'min:1', 'max:1000000000000'],
        ]);
        /** @var list<array{insumo_id: int, pedido_mil: int}> $lineas */
        $lineas = $peticion->array('lineas');

        return new JsonResponse(['id' => $this->pedidos->pedir(
            $peticion->integer('local_origen_id'), $peticion->integer('central_id'), $lineas, $peticion->string('nota')->trim()->value() ?: null,
        )->id], 201);
    }

    public function despachar(Request $peticion, int $pedidoCentral): Response
    {
        $peticion->validate([
            'lineas' => ['required', 'array', 'list', 'min:1', 'max:200'],
            'lineas.*.linea_id' => ['required', 'integer:strict', 'min:1'],
            'lineas.*.despachado_mil' => ['required', 'integer:strict', 'min:0', 'max:1000000000000'],
            'lineas.*.lote_id' => ['nullable', 'integer:strict', 'min:1'],
        ]);
        /** @var list<array{linea_id: int, despachado_mil: int, lote_id?: int|null}> $lineas */
        $lineas = $peticion->array('lineas');
        $this->pedidos->despachar($pedidoCentral, $lineas);

        return response()->noContent();
    }

    public function recibir(Request $peticion, int $pedidoCentral): Response
    {
        $peticion->validate([
            'nota' => ['nullable', 'string', 'max:500'],
            'lineas' => ['required', 'array', 'list', 'min:1', 'max:200'],
            'lineas.*.linea_id' => ['required', 'integer:strict', 'min:1', 'distinct'],
            'lineas.*.recibido_mil' => ['required', 'integer:strict', 'min:0', 'max:1000000000000'],
        ]);
        /** @var list<array{linea_id: int, recibido_mil: int}> $lineas */
        $lineas = $peticion->array('lineas');
        $this->pedidos->recibir($pedidoCentral, $lineas, $peticion->string('nota')->value());

        return response()->noContent();
    }

    public function anular(Request $peticion, int $pedidoCentral): Response
    {
        $this->pedidos->anular($pedidoCentral, Motivo::de($peticion));

        return response()->noContent();
    }

    /** @return Builder<PedidoCentral> */
    private static function consulta(): Builder
    {
        $consulta = PedidoCentral::query()->select('pedido_central.*')
            ->selectSub(LineaDePedido::query()->selectRaw('count(distinct insumo_id)')->whereColumn('pedido_id', 'pedido_central.id'), 'productos');
        foreach (['local_origen_id' => Local::class, 'central_id' => Local::class, 'pedido_por' => Persona::class, 'despachado_por' => Persona::class, 'recibido_por' => Persona::class] as $columna => $modelo) {
            $consulta = Nombres::agregar($consulta, $columna, $modelo::query());
        }

        return $consulta;
    }

    /** @return array<string, mixed> */
    private static function presentar(PedidoCentral $pedido): array
    {
        return [
            ...$pedido->only(['id', 'local_origen_id', 'central_id']),
            'local' => $pedido->getAttribute('nombre_de_local_origen_id'),
            'central' => $pedido->getAttribute('nombre_de_central_id'),
            'productos' => $pedido->getAttribute('productos'),
            'estado' => $pedido->anulado_en === null ? $pedido->estado->value : 'anulado',
            'pedido_en' => EnUtc::de($pedido->pedido_en),
            'despachado_en' => EnUtc::de($pedido->despachado_en),
            'recibido_en' => EnUtc::de($pedido->recibido_en),
        ];
    }
}
