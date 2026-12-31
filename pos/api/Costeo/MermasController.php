<?php

namespace Pos\Api\Costeo;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Pos\Application\Costeo\RegistrarMerma;
use Pos\Domain\Costeo\CausaDeMerma;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Costeo\Insumo;
use Pos\Infrastructure\Costeo\MermaRegistrada;
use Pos\Infrastructure\Costeo\Plato;
use Pos\Infrastructure\Permisos\Persona;

final readonly class MermasController
{
    public function __construct(private RegistrarMerma $registrar, private VeCostos $veCostos) {}

    public function listar(Request $peticion): JsonResponse
    {
        $localId = $peticion->integer('local_id');
        $consulta = self::delPeriodo($peticion);
        Nombres::agregar($consulta, 'insumo_id', Insumo::query());
        Nombres::agregar($consulta, 'producto_id', Plato::query());
        Nombres::agregar($consulta, 'registrado_por', Persona::query());
        $consulta->selectSub(Insumo::query()->select('unidad_consumo')->whereColumn('insumo.id', 'merma.insumo_id'), 'unidad_consumo');
        $conCostos = $this->veCostos->en($localId);

        return Pagina::de($peticion, $consulta, new Orden("mermas-$localId", ['ocurrido_en' => 'desc'], 'id'), fn (MermaRegistrada $merma): array => [
            'id' => $merma->id,
            'ocurrido_en' => $merma->ocurrido_en,
            'clase' => $merma->clase,
            'causa' => $merma->causa,
            'detalle' => $merma->causa_texto,
            'insumo_id' => $merma->insumo_id,
            'insumo' => $merma->getAttribute('nombre_de_insumo_id'),
            'producto_id' => $merma->producto_id,
            'producto' => $merma->getAttribute('nombre_de_producto_id'),
            'unidad_consumo' => $merma->getAttribute('unidad_consumo'),
            'cantidad_mil' => $merma->cantidad_mil,
            'costo_cent' => $conCostos ? $merma->costo_cent : null,
            'registrado_por' => $merma->getAttribute('nombre_de_registrado_por'),
        ]);
    }

    public function resumen(Request $peticion): JsonResponse
    {
        $mermas = self::delPeriodo($peticion);

        return new JsonResponse([
            'registros' => $mermas->clone()->count(),
            'costo_cent' => $this->veCostos->en($peticion->integer('local_id')) ? (int) $mermas->sum('costo_cent') : null,
        ]);
    }

    public function registrar(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'insumo_id' => ['required', 'integer:strict', 'min:1'],
            'cantidad_mil' => ['required', 'integer:strict', 'min:1', 'max:1000000000000'],
            'causa' => ['required', Rule::enum(CausaDeMerma::class)],
            'detalle' => ['nullable', 'string', 'max:200'],
        ]);
        $detalle = trim($peticion->string('detalle')->value());

        return new JsonResponse(['id' => $this->registrar->deAlmacen(
            $peticion->integer('local_id'),
            $peticion->integer('insumo_id'),
            $peticion->integer('cantidad_mil'),
            CausaDeMerma::from($peticion->string('causa')->value()),
            $detalle === '' ? null : $detalle,
        )], 201);
    }

    /** @return Builder<MermaRegistrada> */
    private static function delPeriodo(Request $peticion): Builder
    {
        $peticion->validate(['desde' => ['nullable', 'date_format:Y-m-d'], 'hasta' => ['nullable', 'date_format:Y-m-d']]);
        $localId = $peticion->integer('local_id');
        $consulta = MermaRegistrada::query()->where('local_id', $localId);
        Calendario::enPeriodo($consulta, 'ocurrido_en', $localId, $peticion->input('desde'), $peticion->input('hasta'));

        return $consulta;
    }
}
