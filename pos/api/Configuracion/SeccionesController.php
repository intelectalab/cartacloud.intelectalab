<?php

namespace Pos\Api\Configuracion;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Application\Carta\Maestros;
use Pos\Application\Costeo\ConfigurarAlertaDePrecio;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Permisos\Local;

final class SeccionesController
{
    private const array EMPRESA = ['razon_social', 'nombre_comercial'];

    private const array ALERTA = ['alerta_precio_bp'];

    private const array AYUDA = ['ayuda_encendida'];

    private const array RECARGO = ['recargo_consumo_bp', 'recargo_texto'];

    private const array METAS = ['meta_laboral_bp', 'meta_insumos_bp', 'factor_popularidad_bp', 'horas_sin_subir'];

    private const array CANALES = ['confirma_mozo'];

    public function verEmpresa(): JsonResponse
    {
        return self::deLaEmpresa(self::EMPRESA);
    }

    public function editarEmpresa(Request $peticion): JsonResponse
    {
        return self::guardarEnEmpresa($peticion->validate([
            'razon_social' => ['sometimes', 'required', 'string', 'max:200'],
            'nombre_comercial' => ['sometimes', 'nullable', 'string', 'max:200'],
        ]), self::EMPRESA);
    }

    public function verAlertaDePrecio(): JsonResponse
    {
        return self::deLaEmpresa(self::ALERTA);
    }

    public function editarAlertaDePrecio(Request $peticion, ConfigurarAlertaDePrecio $alerta): JsonResponse
    {
        $peticion->validate(['alerta_precio_bp' => ['required', 'integer:strict']]);
        $alerta->cambiar($peticion->integer('alerta_precio_bp'));

        return self::deLaEmpresa(self::ALERTA);
    }

    public function verAyuda(): JsonResponse
    {
        return self::deLaEmpresa(self::AYUDA);
    }

    public function editarAyuda(Request $peticion): JsonResponse
    {
        return self::guardarEnEmpresa($peticion->validate(['ayuda_encendida' => ['required', 'boolean']]), self::AYUDA);
    }

    public function verRecargo(Request $peticion): JsonResponse
    {
        return self::delLocal($peticion, self::RECARGO);
    }

    public function editarRecargo(Request $peticion): JsonResponse
    {
        return self::guardarEnLocal($peticion, $peticion->validate([
            'recargo_consumo_bp' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:1300'],
            'recargo_texto' => ['sometimes', 'nullable', 'string', 'max:300'],
        ]), self::RECARGO);
    }

    public function verMetas(Request $peticion): JsonResponse
    {
        return self::delLocal($peticion, self::METAS);
    }

    public function editarMetas(Request $peticion): JsonResponse
    {
        return self::guardarEnLocal($peticion, $peticion->validate([
            'meta_laboral_bp' => ['sometimes', 'nullable', 'integer:strict', 'min:0', 'max:10000'],
            'meta_insumos_bp' => ['sometimes', 'nullable', 'integer:strict', 'min:0', 'max:10000'],
            'factor_popularidad_bp' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:20000'],
            'horas_sin_subir' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:72'],
        ]), self::METAS);
    }

    public function verCanales(Request $peticion): JsonResponse
    {
        return self::delLocal($peticion, self::CANALES);
    }

    public function editarCanales(Request $peticion): JsonResponse
    {
        return self::guardarEnLocal($peticion, $peticion->validate(['confirma_mozo' => ['required', 'boolean']]), self::CANALES);
    }

    public function verPlan(): JsonResponse
    {
        return self::deLaEmpresa(['ruc', 'plan', 'estado_suscripcion']);
    }

    /** @param  list<string>  $campos */
    private static function deLaEmpresa(array $campos): JsonResponse
    {
        return new JsonResponse(Empresa::actual()->only($campos));
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  list<string>  $campos
     */
    private static function guardarEnEmpresa(array $datos, array $campos): JsonResponse
    {
        return new JsonResponse(Maestros::editar(Empresa::class, Empresa::actual()->id, $datos)->only($campos));
    }

    /** @param  list<string>  $campos */
    private static function delLocal(Request $peticion, array $campos): JsonResponse
    {
        $local = $peticion->filled('local_id') ? Local::query()->findOrFail($peticion->integer('local_id')) : null;

        return new JsonResponse($local?->only($campos) ?? array_fill_keys($campos, null));
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  list<string>  $campos
     */
    private static function guardarEnLocal(Request $peticion, array $datos, array $campos): JsonResponse
    {
        return new JsonResponse(Maestros::editar(Local::class, $peticion->integer('local_id'), $datos)->only($campos));
    }
}
