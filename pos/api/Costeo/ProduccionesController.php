<?php

namespace Pos\Api\Costeo;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Api\Rangos;
use Pos\Application\Costeo\RegistrarProduccion;
use Pos\Domain\Costeo\TipoDeMovimientoDeStock;
use Pos\Infrastructure\Costeo\Almacen;
use Pos\Infrastructure\Costeo\Insumo;
use Pos\Infrastructure\Costeo\Movimiento;

final readonly class ProduccionesController
{
    public function __construct(private RegistrarProduccion $registrar, private VeCostos $veCostos) {}

    public function listar(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'insumo_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $localId = $peticion->integer('local_id');
        $consulta = Nombres::agregar(Movimiento::query(), 'insumo_id', Insumo::query())
            ->selectSub(Insumo::query()->select('unidad_consumo')->whereColumn('insumo.id', 'movimiento_inventario.insumo_id'), 'unidad_consumo')
            ->whereIn('almacen_id', Almacen::query()->select('id')->where('local_id', $localId))
            ->where('tipo', TipoDeMovimientoDeStock::ProduccionEntrada->value);
        Rangos::iguales($peticion, $consulta, ['insumo_id']);
        Rangos::deFecha($peticion, $consulta, 'desde', 'hasta', 'fecha');
        $conCostos = $this->veCostos->en($localId);

        return Pagina::de($peticion, $consulta, new Orden("producciones-$localId", ['creado_en' => 'desc'], 'id'), fn (Movimiento $entrada): array => [
            'id' => $entrada->getAttribute('origen_id'),
            'creado_en' => $entrada->creado_en,
            'insumo_id' => $entrada->insumo_id,
            'insumo' => $entrada->getAttribute('nombre_de_insumo_id'),
            'unidad_consumo' => $entrada->getAttribute('unidad_consumo'),
            'cantidad_mil' => $entrada->cantidad_mil,
            'costo_unit_mc' => $conCostos ? $entrada->costo_unit_mc : null,
        ]);
    }

    public function registrar(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'insumo_id' => ['required', 'integer:strict', 'min:1'],
            'tandas_mil' => ['required', 'integer:strict', 'min:1', 'max:1000000000'],
            'producido_mil' => ['required', 'integer:strict', 'min:1', 'max:1000000000000'],
        ]);

        return new JsonResponse(['id' => $this->registrar->producir(
            $peticion->integer('local_id'),
            $peticion->integer('insumo_id'),
            $peticion->integer('tandas_mil'),
            $peticion->integer('producido_mil'),
        )], 201);
    }
}
