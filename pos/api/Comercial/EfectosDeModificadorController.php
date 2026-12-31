<?php

namespace Pos\Api\Comercial;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Application\Comercial\EfectosDeModificadores;
use Pos\Infrastructure\Carta\Modificador;
use Pos\Infrastructure\Comercial\EfectoDeModificador;
use Pos\Infrastructure\Costeo\Insumo;

final class EfectosDeModificadorController
{
    public function ver(int $modificador): JsonResponse
    {
        Modificador::query()->findOrFail($modificador);
        $efectos = EfectoDeModificador::query()->where('modificador_id', $modificador)->whereNull('retirado_en')->orderBy('insumo_id')->get();
        $insumos = Insumo::query()->findMany($efectos->pluck('insumo_id'))->keyBy('id');

        return new JsonResponse(['modificador_id' => $modificador, 'insumos' => $efectos->map(fn (EfectoDeModificador $efecto): array => [
            'insumo_id' => $efecto->insumo_id, 'delta_mil' => $efecto->delta_mil,
            'nombre' => $insumos[$efecto->insumo_id]->nombre, 'unidad' => $insumos[$efecto->insumo_id]->unidad_consumo,
        ])->all()]);
    }

    public function guardar(Request $peticion, int $modificador): JsonResponse
    {
        $datos = $peticion->validate([
            'insumos' => ['present', 'list', 'max:20'],
            'insumos.*.insumo_id' => ['required', 'integer:strict', 'distinct'],
            'insumos.*.delta_mil' => ['required', 'integer:strict', 'min:-1000000000', 'max:1000000000'],
        ]);
        foreach ($datos['insumos'] as $posicion => $insumo) {
            if ($insumo['delta_mil'] === 0) {
                throw Problema::de(CodigoDeError::DatosInvalidos, ["insumos.$posicion.delta_mil" => 'Escribe una cantidad distinta de cero.']);
            }
        }
        EfectosDeModificadores::guardar($modificador, array_values($datos['insumos']));

        return $this->ver($modificador);
    }
}
