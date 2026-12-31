<?php

namespace Pos\Api\Costeo;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Pos\Application\Costeo\CompraRecibida;
use Pos\Application\Costeo\LineaComprada;
use Pos\Application\Costeo\RegistrarCompra;
use Pos\Domain\Costeo\ComprobanteDeCompra;
use Pos\Infrastructure\Costeo\AlertasDeCompra;
use Pos\Infrastructure\Costeo\Almacen;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Costeo\Insumo;
use Pos\Infrastructure\Costeo\LineaDeRecepcion;
use Pos\Infrastructure\Costeo\Proveedor;
use Pos\Infrastructure\Costeo\Recepcion;
use Pos\Infrastructure\Permisos\Persona;

final readonly class ComprasController
{
    public function __construct(
        private RegistrarCompra $registrar,
        private AlertasDeCompra $alertas,
        private VeCostos $veCostos,
    ) {}

    public function listar(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'proveedor_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
        ]);
        $localId = $peticion->integer('local_id');
        $consulta = Nombres::agregar(Recepcion::query(), 'proveedor_id', Proveedor::query(), 'razon_social')
            ->selectSub(LineaDeRecepcion::query()->selectRaw('count(*)')->whereColumn('recepcion_id', 'recepcion.id'), 'lineas')
            ->whereIn('almacen_id', Almacen::query()->select('id')->where('local_id', $localId))
            ->when($peticion->filled('proveedor_id'), fn ($compras) => $compras->where('proveedor_id', $peticion->integer('proveedor_id')));
        Calendario::enPeriodo($consulta, 'recibido_en', $localId, $peticion->input('desde'), $peticion->input('hasta'));

        return Pagina::de($peticion, $consulta, new Orden("recepciones-$localId", ['recibido_en' => 'desc'], 'id'), fn (Recepcion $compra): array => [
            ...self::resumen($compra),
            'proveedor' => $compra->getAttribute('nombre_de_proveedor_id'),
            'lineas' => $compra->getAttribute('lineas'),
        ]);
    }

    public function ver(int $recepcion): JsonResponse
    {
        return new JsonResponse($this->detalle($recepcion));
    }

    public function registrar(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'proveedor_id' => ['required', 'integer:strict', 'min:1'],
            'tipo_comprobante' => ['required', Rule::enum(ComprobanteDeCompra::class)],
            'doc_proveedor' => ['nullable', 'string', 'max:30'],
            'lineas' => ['required', 'array', 'min:1', 'max:100'],
            'lineas.*.insumo_id' => ['required', 'integer:strict', 'min:1', 'distinct'],
            'lineas.*.cantidad_compra_mil' => ['required', 'integer:strict', 'min:1', 'max:1000000000'],
            'lineas.*.precio_unit_compra_cent' => ['required', 'integer:strict', 'min:0', 'max:1000000000'],
            'lineas.*.igv_unit_compra_cent' => ['required', 'integer:strict', 'min:0', 'max:1000000000'],
            'lineas.*.da_credito_fiscal' => ['nullable', 'boolean'],
        ]);
        $documento = trim($peticion->string('doc_proveedor')->value());
        $resultado = $this->registrar->recibir(new CompraRecibida(
            $peticion->integer('local_id'),
            $peticion->integer('proveedor_id'),
            ComprobanteDeCompra::from($peticion->string('tipo_comprobante')->value()),
            $documento === '' ? null : $documento,
            array_values($peticion->collect('lineas')->map(function (mixed $linea): LineaComprada {
                $datos = new Request((array) $linea);

                return new LineaComprada(
                    $datos->integer('insumo_id'),
                    $datos->integer('cantidad_compra_mil'),
                    $datos->integer('precio_unit_compra_cent'),
                    $datos->integer('igv_unit_compra_cent'),
                    $datos->input('da_credito_fiscal') === null ? null : $datos->boolean('da_credito_fiscal'),
                );
            })->all()),
        ));

        return new JsonResponse($this->detalle($resultado->recepcionId), 201);
    }

    /** @return array<string, mixed> */
    private function detalle(int $id): array
    {
        $compra = Recepcion::query()->findOrFail($id);
        $lineas = LineaDeRecepcion::query()->where('recepcion_id', $id)->orderBy('id')->get();
        $insumos = Insumo::query()->findMany($lineas->pluck('insumo_id'))->keyBy('id');

        return [
            ...self::resumen($compra),
            'local_id' => $compra->localId(),
            'proveedor' => Proveedor::query()->findOrFail($compra->proveedor_id)->razon_social,
            'recibido_por' => Persona::query()->find($compra->recibido_por)?->nombre,
            'lineas' => $lineas->map(fn (LineaDeRecepcion $linea): array => [
                ...$linea->makeHidden(['tenant_id', 'recepcion_id'])->attributesToArray(),
                'nombre' => $insumos->get($linea->insumo_id)?->nombre,
                'unidad_compra' => $insumos->get($linea->insumo_id)?->unidad_compra,
            ])->all(),
            'alertas' => $this->alertas->de($compra, $this->veCostos->en($compra->localId())),
        ];
    }

    /** @return array<string, mixed> */
    private static function resumen(Recepcion $compra): array
    {
        return [
            'id' => $compra->id,
            'proveedor_id' => $compra->proveedor_id,
            'tipo_comprobante' => $compra->tipo_comprobante,
            'doc_proveedor' => $compra->doc_proveedor,
            'total_cent' => $compra->total_cent,
            'recibido_en' => $compra->recibido_en,
        ];
    }
}
