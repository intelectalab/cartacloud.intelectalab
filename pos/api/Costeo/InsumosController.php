<?php

namespace Pos\Api\Costeo;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Pos\Api\Busqueda;
use Pos\Api\Motivo;
use Pos\Api\Rangos;
use Pos\Application\Costeo\AdministrarInsumos;
use Pos\Application\Costeo\DatosDeInsumo;
use Pos\Domain\Costeo\ModoDeDescarga;
use Pos\Infrastructure\Costeo\AlergenosGuardados;
use Pos\Infrastructure\Costeo\Insumo;
use Pos\Infrastructure\Costeo\InsumosGuardados;

final readonly class InsumosController
{
    public function __construct(
        private AdministrarInsumos $administrar,
        private InsumosGuardados $insumos,
        private AlergenosGuardados $alergenos,
    ) {}

    public function alergenos(): JsonResponse
    {
        return new JsonResponse(['datos' => $this->alergenos->todos(), 'siguiente_cursor' => null]);
    }

    public function listar(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'activo' => ['nullable', 'in:true,false'],
            'es_preparacion' => ['nullable', 'in:true,false'],
            'modo_descarga' => ['nullable', Rule::enum(ModoDeDescarga::class)],
            'proveedor_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
        ]);
        $consulta = Insumo::query();
        foreach (['activo', 'es_preparacion'] as $columna) {
            if ($peticion->filled($columna)) {
                $consulta->where($columna, $peticion->boolean($columna));
            }
        }
        if ($peticion->filled('proveedor_id')) {
            InsumosGuardados::delProveedor($consulta, $peticion->integer('proveedor_id'));
        }
        Rangos::iguales($peticion, $consulta, ['modo_descarga']);
        Busqueda::aplicar($peticion, $consulta, ['nombre']);

        return Pagina::de($peticion, $consulta, new Orden('insumos', ['nombre' => 'asc']), $this->presentar(...));
    }

    public function ver(int $insumo): JsonResponse
    {
        return new JsonResponse($this->presentar(Insumo::query()->findOrFail($insumo)));
    }

    public function crear(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'unidad_compra' => ['required', 'string', 'max:20'],
            'unidad_consumo' => ['required', 'string', 'max:20'],
            'factor_conversion' => ['required', 'integer:strict', 'min:1', 'max:1000000000'],
            'modo_descarga' => ['required', Rule::enum(ModoDeDescarga::class)],
            'es_preparacion' => ['sometimes', 'required', 'boolean'],
            'stock_minimo_mil' => ['nullable', 'integer:strict', 'min:0', 'max:1000000000000'],
            'alergeno_ids' => ['sometimes', 'array', 'max:50'],
            'alergeno_ids.*' => ['required', 'integer:strict', 'min:1'],
        ]);
        $insumo = $this->administrar->crear(self::leer($datos), self::alergenosDe($datos) ?? []);

        return new JsonResponse($this->presentar($insumo->refresh()), 201);
    }

    public function editar(Request $peticion, int $insumo): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:120'],
            'unidad_compra' => ['sometimes', 'required', 'string', 'max:20'],
            'unidad_consumo' => ['sometimes', 'required', 'string', 'max:20'],
            'factor_conversion' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:1000000000'],
            'modo_descarga' => ['sometimes', 'required', Rule::enum(ModoDeDescarga::class)],
            'es_preparacion' => ['sometimes', 'required', 'boolean'],
            'stock_minimo_mil' => ['nullable', 'integer:strict', 'min:0', 'max:1000000000000'],
            'alergeno_ids' => ['sometimes', 'array', 'max:50'],
            'alergeno_ids.*' => ['required', 'integer:strict', 'min:1'],
        ]);
        $actual = Insumo::query()->findOrFail($insumo);
        $this->administrar->editar($insumo, self::leer([...$actual->attributesToArray(), ...$datos]), self::alergenosDe($datos));

        return new JsonResponse($this->presentar($actual->refresh()));
    }

    public function archivar(Request $peticion, int $insumo): Response
    {
        $this->administrar->archivar($insumo, Motivo::de($peticion));

        return response()->noContent();
    }

    public function reactivar(int $insumo): Response
    {
        $this->administrar->reactivar($insumo);

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function presentar(Insumo $insumo): array
    {
        return [
            ...$insumo->makeHidden('tenant_id')->attributesToArray(),
            'alergeno_ids' => $this->alergenos->deInsumo($insumo->id),
            'unidad_en_uso' => $this->insumos->tieneUnidadEnUso($insumo->id),
        ];
    }

    /** @param  array<string, mixed>  $datos */
    private static function leer(array $datos): DatosDeInsumo
    {
        $datos = new Request($datos);

        return new DatosDeInsumo(
            $datos->string('nombre')->value(),
            $datos->string('unidad_compra')->value(),
            $datos->string('unidad_consumo')->value(),
            $datos->integer('factor_conversion'),
            ModoDeDescarga::from($datos->string('modo_descarga')->value()),
            $datos->boolean('es_preparacion'),
            $datos->input('stock_minimo_mil') === null ? null : $datos->integer('stock_minimo_mil'),
        );
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return list<int>|null
     */
    private static function alergenosDe(array $datos): ?array
    {
        $elegidos = $datos['alergeno_ids'] ?? null;

        return is_array($elegidos) ? array_values(array_filter($elegidos, is_int(...))) : null;
    }
}
