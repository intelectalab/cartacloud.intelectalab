<?php

namespace Pos\Api\Costeo;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pos\Api\Busqueda;
use Pos\Api\Motivo;
use Pos\Application\Costeo\AdministrarProveedores;
use Pos\Infrastructure\Costeo\Proveedor;

final readonly class ProveedoresController
{
    public function __construct(private AdministrarProveedores $administrar) {}

    public function listar(Request $peticion): JsonResponse
    {
        $peticion->validate(['activo' => ['nullable', 'in:true,false']]);
        $consulta = Proveedor::query()->when($peticion->filled('activo'), fn ($proveedores) => $proveedores->where('activo', $peticion->boolean('activo')));
        Busqueda::aplicar($peticion, $consulta, ['razon_social', 'ruc', 'contacto']);

        return Pagina::de($peticion, $consulta, new Orden('proveedores', ['razon_social' => 'asc']), self::presentar(...));
    }

    public function ver(int $proveedor): JsonResponse
    {
        return new JsonResponse(self::presentar(Proveedor::query()->findOrFail($proveedor)));
    }

    public function crear(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate([
            'razon_social' => ['required', 'string', 'max:200'],
            'ruc' => ['nullable', 'string', 'digits:11'],
            'contacto' => ['nullable', 'string', 'max:120'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'dias_credito' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:365'],
        ]);

        return new JsonResponse(self::presentar($this->administrar->crear($datos)), 201);
    }

    public function editar(Request $peticion, int $proveedor): JsonResponse
    {
        $datos = $peticion->validate([
            'razon_social' => ['sometimes', 'required', 'string', 'max:200'],
            'ruc' => ['nullable', 'string', 'digits:11'],
            'contacto' => ['nullable', 'string', 'max:120'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'dias_credito' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:365'],
        ]);

        return new JsonResponse(self::presentar($this->administrar->editar($proveedor, $datos)));
    }

    public function archivar(Request $peticion, int $proveedor): Response
    {
        $this->administrar->archivar($proveedor, Motivo::de($peticion));

        return response()->noContent();
    }

    public function reactivar(int $proveedor): Response
    {
        $this->administrar->reactivar($proveedor);

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private static function presentar(Proveedor $proveedor): array
    {
        return $proveedor->makeHidden('tenant_id')->attributesToArray();
    }
}
