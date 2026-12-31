<?php

namespace Pos\Api\Configuracion;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pos\Api\Busqueda;
use Pos\Api\Motivo;
use Pos\Application\Carta\Maestros;
use Pos\Application\Configuracion\AdministrarLocales;
use Pos\Infrastructure\Configuracion\Impresora;

final class ImpresorasController
{
    public function listar(Request $peticion): JsonResponse
    {
        $consulta = Impresora::query()->when($peticion->filled('local_id'), fn ($filas) => $filas->where('local_id', $peticion->integer('local_id')));
        Busqueda::aplicar($peticion, $consulta, ['nombre']);

        return Pagina::de($peticion, $consulta, new Orden('impresoras', ['nombre' => 'asc']), self::presentar(...));
    }

    public function ver(int $impresora): JsonResponse
    {
        return new JsonResponse(self::presentar(Impresora::query()->findOrFail($impresora)));
    }

    public function crear(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate([
            'local_id' => ['required', 'integer:strict'],
            'nombre' => ['required', 'string', 'max:120'],
            'conexion' => ['sometimes', 'required', 'in:red,sistema'],
            'ip' => ['required_unless:conexion,sistema', 'nullable', 'ipv4'],
            'nombre_sistema' => ['required_if:conexion,sistema', 'nullable', 'string', 'max:260'],
            'puerto' => ['required', 'integer:strict', 'min:1', 'max:65535'],
            'ancho_mm' => ['required', 'integer:strict', 'in:58,80'],
            'uso' => ['required', 'in:comanda,comprobante,ambos'],
            'area_preparacion_id' => ['sometimes', 'nullable', 'integer:strict'],
            'abre_cajon' => ['sometimes', 'required', 'boolean'],
        ]);

        return new JsonResponse(self::presentar(Maestros::crear(new Impresora($datos), AdministrarLocales::comprobarImpresora(...))), 201);
    }

    public function editar(Request $peticion, int $impresora): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:120'],
            'conexion' => ['sometimes', 'required', 'in:red,sistema'],
            'ip' => ['sometimes', 'nullable', 'ipv4'],
            'nombre_sistema' => ['sometimes', 'nullable', 'string', 'max:260'],
            'puerto' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:65535'],
            'ancho_mm' => ['sometimes', 'required', 'integer:strict', 'in:58,80'],
            'uso' => ['sometimes', 'required', 'in:comanda,comprobante,ambos'],
            'area_preparacion_id' => ['sometimes', 'nullable', 'integer:strict'],
            'abre_cajon' => ['sometimes', 'required', 'boolean'],
        ]);

        return new JsonResponse(self::presentar(Maestros::editar(Impresora::class, $impresora, $datos, AdministrarLocales::comprobarImpresora(...))));
    }

    public function archivar(Request $peticion, int $impresora): Response
    {
        Maestros::archivar(Impresora::class, $impresora, Motivo::de($peticion), 'activa');

        return response()->noContent();
    }

    public function reactivar(int $impresora): Response
    {
        Maestros::reactivar(Impresora::class, $impresora, 'activa', AdministrarLocales::comprobarImpresora(...));

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private static function presentar(Impresora $impresora): array
    {
        return $impresora->makeHidden('tenant_id')->attributesToArray();
    }
}
