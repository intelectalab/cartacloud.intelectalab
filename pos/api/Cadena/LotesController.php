<?php

namespace Pos\Api\Cadena;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Api\Costeo\Nombres;
use Pos\Api\EnUtc;
use Pos\Api\Periodo;
use Pos\Application\Cadena\ProducirLote;
use Pos\Domain\Cadena\RendimientoDeLote;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Cadena\LineaDePedido;
use Pos\Infrastructure\Cadena\Lote;
use Pos\Infrastructure\Cadena\PedidoCentral;
use Pos\Infrastructure\Cadena\ResumenDeCentral;
use Pos\Infrastructure\Costeo\Insumo;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Permisos\Persona;

final readonly class LotesController
{
    public function __construct(private ProducirLote $producir, private Alcance $alcance) {}

    public function listar(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'central_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
            'insumo_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
            'con_saldo' => ['nullable', 'in:true,false'],
        ]);
        $consulta = self::consulta()
            ->when($peticion->filled('central_id'), fn (Builder $lotes) => $lotes->where('local_id', $peticion->integer('central_id')))
            ->when($peticion->filled('insumo_id'), fn (Builder $lotes) => $lotes->where('insumo_id', $peticion->integer('insumo_id')))
            ->when($peticion->filled('con_saldo'), fn (Builder $lotes) => $lotes->where('producido_mil', $peticion->boolean('con_saldo') ? '>' : '<=', LineaDePedido::query()
                ->selectRaw('coalesce(sum(despachado_mil), 0)')->whereColumn('lote_id', 'lote_produccion.id')));
        Filtros::porDiaDelLocal($peticion, $consulta, 'producido_en');
        Filtros::porResponsable($peticion, $consulta, ['registrado_por']);
        Filtros::porTexto($peticion, $consulta, ['codigo_lote'], ['insumo_id' => Insumo::query(), 'local_id' => Local::query(), 'registrado_por' => Persona::query()]);
        $conCostos = $this->veCostos();

        return Pagina::de($peticion, $consulta, new Orden('lotes', ['producido_en' => 'desc'], 'id'), fn (Lote $lote): array => self::presentar($lote, $conCostos));
    }

    public function ver(int $lote): JsonResponse
    {
        $uno = self::consulta()->findOrFail($lote);
        $conCostos = $this->veCostos();
        $lineas = LineaDePedido::query()->where('lote_id', $lote)->orderBy('id')->get();
        $pedidos = Nombres::agregar(PedidoCentral::query(), 'local_origen_id', Local::query())->findMany($lineas->pluck('pedido_id')->unique())->keyBy('id');

        return new JsonResponse([
            ...self::presentar($uno, $conCostos),
            'costo_total_cent' => $conCostos ? $uno->costo_total_cent : null,
            'registro' => $uno->getAttribute('nombre_de_registrado_por'),
            'destinos' => $lineas->map(function (LineaDePedido $linea) use ($pedidos): array {
                $pedido = $pedidos->get($linea->pedido_id);

                return [
                    'pedido_id' => $linea->pedido_id,
                    'local' => $pedido?->getAttribute('nombre_de_local_origen_id'),
                    'estado' => $pedido?->estado->value,
                    'despachado_mil' => $linea->despachado_mil,
                    'recibido_mil' => $linea->recibido_mil,
                    'despachado_en' => EnUtc::de($pedido?->despachado_en),
                ];
            })->all(),
        ]);
    }

    public function registrar(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'central_id' => ['required', 'integer:strict', 'min:1'],
            'insumo_id' => ['required', 'integer:strict', 'min:1'],
            'tandas_mil' => ['required', 'integer:strict', 'min:1', 'max:1000000000'],
            'producido_mil' => ['required', 'integer:strict', 'min:1', 'max:1000000000000'],
        ]);
        $lote = $this->producir->registrar(
            $peticion->integer('central_id'), $peticion->integer('insumo_id'), $peticion->integer('tandas_mil'), $peticion->integer('producido_mil'),
        );

        return new JsonResponse(['id' => $lote->id, 'codigo' => $lote->codigo_lote], 201);
    }

    public function resumen(Request $peticion): JsonResponse
    {
        $periodo = Periodo::de($peticion);
        $conCostos = $this->veCostos();

        return new JsonResponse(['desde' => $periodo->desde, 'hasta' => $periodo->hasta, ...ResumenDeCentral::de($periodo->desde, $periodo->hasta, $conCostos)]);
    }

    private function veCostos(): bool
    {
        return $this->alcance->tiene(Capacidad::RecetaVerCosto, null);
    }

    /** @return Builder<Lote> */
    private static function consulta(): Builder
    {
        $consulta = Nombres::agregar(Lote::query(), 'insumo_id', Insumo::query());
        $consulta->selectSub(Insumo::query()->select('unidad_consumo')->whereColumn('insumo.id', 'lote_produccion.insumo_id'), 'unidad_consumo');
        $consulta->selectSub(LineaDePedido::query()->selectRaw('coalesce(sum(despachado_mil), 0)::bigint')->whereColumn('lote_id', 'lote_produccion.id'), 'despachado');
        $consulta = Nombres::agregar($consulta, 'local_id', Local::query());

        return Nombres::agregar($consulta, 'registrado_por', Persona::query());
    }

    /** @return array<string, mixed> */
    private static function presentar(Lote $lote, bool $conCostos): array
    {
        $rendimiento = RendimientoDeLote::guardado($lote->teorico_mil, $lote->producido_mil);

        return [
            'id' => $lote->id,
            'codigo' => $lote->codigo_lote,
            'central_id' => $lote->local_id,
            'central' => $lote->getAttribute('nombre_de_local_id'),
            'insumo_id' => $lote->insumo_id,
            'insumo' => $lote->getAttribute('nombre_de_insumo_id'),
            'unidad_consumo' => $lote->getAttribute('unidad_consumo'),
            'teorico_mil' => $lote->teorico_mil,
            'producido_mil' => $lote->producido_mil,
            'merma_mil' => $rendimiento->mermaMil,
            'merma_bp' => $rendimiento->mermaBp,
            'queda_mil' => $lote->producido_mil - $lote->getAttribute('despachado'),
            'costo_unit_mc' => $conCostos ? $lote->costo_unit_mc : null,
            'producido_en' => EnUtc::de($lote->producido_en),
        ];
    }
}
