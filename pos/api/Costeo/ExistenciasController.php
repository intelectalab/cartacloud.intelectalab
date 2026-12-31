<?php

namespace Pos\Api\Costeo;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Api\Busqueda;
use Pos\Domain\Costeo\Costo;
use Pos\Infrastructure\Costeo\EstadoDeStock;
use Pos\Infrastructure\Costeo\Insumo;
use Pos\Infrastructure\Costeo\Movimiento;
use Pos\Infrastructure\Costeo\StockDelLocal;

final readonly class ExistenciasController
{
    public function __construct(private StockDelLocal $stock, private VeCostos $veCostos) {}

    public function listar(Request $peticion): JsonResponse
    {
        $peticion->validate(['por_comprar' => ['nullable', 'in:true,false']]);
        $localId = $peticion->integer('local_id');
        $consulta = $this->stock->insumos($localId);
        if ($peticion->boolean('por_comprar')) {
            $this->stock->porComprar($consulta);
        }
        Busqueda::aplicar($peticion, $consulta, ['insumo.nombre']);
        $conCostos = $this->veCostos->en($localId);

        return Pagina::de($peticion, $consulta, new Orden("existencias-$localId", ['nombre' => 'asc']), function (Insumo $insumo) use ($conCostos): array {
            $cantidad = (int) $insumo->getAttribute('cantidad_mil');
            $costo = (int) $insumo->getAttribute('costo_promedio_mc');

            return [
                'id' => $insumo->id,
                'nombre' => $insumo->nombre,
                'unidad_consumo' => $insumo->unidad_consumo,
                'unidad_compra' => $insumo->unidad_compra,
                'factor_conversion' => $insumo->factor_conversion,
                'stock_minimo_mil' => $insumo->stock_minimo_mil,
                'cantidad_mil' => $cantidad,
                'estado' => EstadoDeStock::segun($cantidad, $insumo->stock_minimo_mil)->value,
                'costo_promedio_mc' => $conCostos ? $costo : null,
                'valor_cent' => $conCostos ? Costo::enCentimos(Costo::deCantidad($cantidad, $costo)) : null,
            ];
        });
    }

    public function resumen(Request $peticion): JsonResponse
    {
        $localId = $peticion->integer('local_id');
        $resumen = $this->stock->resumen($localId);

        return new JsonResponse($this->veCostos->en($localId) ? $resumen : [...$resumen, 'valor_cent' => null]);
    }

    public function kardex(Request $peticion, int $insumo): JsonResponse
    {
        Insumo::query()->findOrFail($insumo);
        $localId = $peticion->integer('local_id');
        $conCostos = $this->veCostos->en($localId);

        return Pagina::de($peticion, $this->stock->kardex($localId, $insumo), new Orden("kardex-$localId-$insumo", ['creado_en' => 'desc'], 'id'), fn (Movimiento $movimiento): array => [
            'id' => $movimiento->id,
            'creado_en' => $movimiento->creado_en,
            'tipo' => $movimiento->tipo,
            'cantidad_mil' => $movimiento->cantidad_mil,
            'costo_unit_mc' => $conCostos ? $movimiento->costo_unit_mc : null,
            'saldo_mil' => $movimiento->getAttribute('saldo_mil'),
        ]);
    }
}
