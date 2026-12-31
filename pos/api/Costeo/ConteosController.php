<?php

namespace Pos\Api\Costeo;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pos\Api\Rangos;
use Pos\Application\Costeo\ContarInventario;
use Pos\Application\Costeo\LineaDelConteo;
use Pos\Infrastructure\Costeo\Almacen;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Costeo\Conteo;
use Pos\Infrastructure\Costeo\Insumo;
use Pos\Infrastructure\Permisos\Persona;

final readonly class ConteosController
{
    public function __construct(private ContarInventario $contar, private VeCostos $veCostos) {}

    public function listar(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'estado' => ['nullable', 'in:contando,por_revisar,cerrado'],
            'iniciado_por' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $localId = $peticion->integer('local_id');
        $consulta = Nombres::agregar(Conteo::query(), 'iniciado_por', Persona::query())
            ->whereIn('almacen_id', Almacen::query()->select('id')->where('local_id', $localId))
            ->when($peticion->filled('estado'), fn (Builder $conteos) => match ($peticion->string('estado')->value()) {
                'cerrado' => $conteos->whereNotNull('cerrado_en'),
                'por_revisar' => $conteos->whereNull('cerrado_en')->whereNotNull('declarado_en'),
                default => $conteos->whereNull('declarado_en'),
            });
        Rangos::iguales($peticion, $consulta, ['iniciado_por']);
        Calendario::enPeriodo($consulta, 'iniciado_en', $localId, $peticion->input('desde'), $peticion->input('hasta'));

        return Pagina::de($peticion, $consulta, new Orden("conteos-$localId", ['iniciado_en' => 'desc'], 'id'), fn (Conteo $conteo): array => [
            ...self::presentar($conteo),
            'iniciado_por' => $conteo->getAttribute('nombre_de_iniciado_por'),
        ]);
    }

    public function ver(int $conteo): JsonResponse
    {
        $guardado = Conteo::query()->findOrFail($conteo);
        $lineas = $this->contar->ver($conteo);
        $insumos = Insumo::query()->findMany(array_map(fn (LineaDelConteo $linea): int => $linea->insumoId, $lineas))->keyBy('id');
        $conCostos = $this->veCostos->en($guardado->localId());

        return new JsonResponse([
            ...self::presentar($guardado),
            'local_id' => $guardado->localId(),
            'iniciado_por' => Persona::query()->find($guardado->iniciado_por)?->nombre,
            'lineas' => array_map(fn (LineaDelConteo $linea): array => [
                'insumo_id' => $linea->insumoId,
                'nombre' => $insumos->get($linea->insumoId)?->nombre,
                'unidad_consumo' => $insumos->get($linea->insumoId)?->unidad_consumo,
                'contado_mil' => $linea->contadoMil,
                'diferencia_mil' => $linea->diferencia?->cantidadMil,
                'valor_cent' => $conCostos ? $linea->diferencia?->valorCent : null,
                'causa' => $linea->causa,
            ], $lineas),
        ]);
    }

    public function abrir(Request $peticion): JsonResponse
    {
        return new JsonResponse(['id' => $this->contar->abrir($peticion->integer('local_id'))], 201);
    }

    public function anotar(Request $peticion, int $conteo): Response
    {
        $peticion->validate([
            'lineas' => ['required', 'array', 'min:1', 'max:1000'],
            'lineas.*.insumo_id' => ['required', 'integer:strict', 'min:1', 'distinct'],
            'lineas.*.contado_mil' => ['required', 'integer:strict', 'min:0', 'max:1000000000000'],
        ]);
        $contados = [];
        foreach ($peticion->collect('lineas') as $linea) {
            $datos = new Request((array) $linea);
            $contados[$datos->integer('insumo_id')] = $datos->integer('contado_mil');
        }
        $this->contar->anotar($conteo, $contados);

        return response()->noContent();
    }

    public function declarar(int $conteo): Response
    {
        $this->contar->declarar($conteo);

        return response()->noContent();
    }

    public function cerrar(Request $peticion, int $conteo): Response
    {
        $peticion->validate([
            'causas' => ['present', 'array', 'max:1000'],
            'causas.*.insumo_id' => ['required', 'integer:strict', 'min:1', 'distinct'],
            'causas.*.causa' => ['required', 'string', 'max:200'],
        ]);
        $causas = [];
        foreach ($peticion->collect('causas') as $linea) {
            $datos = new Request((array) $linea);
            $causas[$datos->integer('insumo_id')] = $datos->string('causa')->value();
        }
        $this->contar->cerrar($conteo, $causas);

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private static function presentar(Conteo $conteo): array
    {
        return [
            'id' => $conteo->id,
            'estado' => $conteo->estado,
            'iniciado_en' => $conteo->iniciado_en,
            'declarado_en' => $conteo->declarado_en,
            'cerrado_en' => $conteo->cerrado_en,
        ];
    }
}
