<?php

namespace Pos\Api\Configuracion;

use Closure;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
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

    private const array CANALES = [
        'carta_publica', 'pide_en_mesa', 'confirma_mozo', 'pide_para_llevar', 'pide_delivery', 'delivery_minimo_cent', 'pide_autopedido', 'recibe_reservas',
        'reserva_desde', 'reserva_hasta', 'reserva_cada_min', 'reserva_dura_min', 'reserva_antes_min', 'reserva_dias', 'reserva_confirma_local', 'usa_fila',
    ];

    private const array HORAS = ['reserva_desde', 'reserva_hasta'];

    private const int LARGO_DE_UNA_HORA = 5;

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
        return self::guardarEnLocal($peticion, $peticion->validate([
            'carta_publica' => ['sometimes', 'required', 'boolean'],
            'pide_en_mesa' => ['sometimes', 'required', 'boolean'],
            'confirma_mozo' => ['sometimes', 'required', 'boolean'],
            'pide_para_llevar' => ['sometimes', 'required', 'boolean'],
            'pide_delivery' => ['sometimes', 'required', 'boolean'],
            'delivery_minimo_cent' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:1000000'],
            'pide_autopedido' => ['sometimes', 'required', 'boolean'],
            'recibe_reservas' => ['sometimes', 'required', 'boolean'],
            'reserva_desde' => ['sometimes', 'nullable', 'date_format:H:i'],
            'reserva_hasta' => ['sometimes', 'nullable', 'date_format:H:i'],
            'reserva_cada_min' => ['sometimes', 'required', 'integer:strict', 'min:15', 'max:240'],
            'reserva_dura_min' => ['sometimes', 'required', 'integer:strict', 'min:30', 'max:480'],
            'reserva_antes_min' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:10080'],
            'reserva_dias' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:365'],
            'reserva_confirma_local' => ['sometimes', 'required', 'boolean'],
            'usa_fila' => ['sometimes', 'required', 'boolean'],
        ]), self::CANALES, self::comprobarReservas(...));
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

        return new JsonResponse($local === null ? array_fill_keys($campos, null) : self::valores($local, $campos));
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  list<string>  $campos
     * @param  Closure(Local): void|null  $comprobar
     */
    private static function guardarEnLocal(Request $peticion, array $datos, array $campos, ?Closure $comprobar = null): JsonResponse
    {
        return new JsonResponse(self::valores(Maestros::editar(Local::class, $peticion->integer('local_id'), $datos, $comprobar), $campos));
    }

    /**
     * @param  list<string>  $campos
     * @return array<string, mixed>
     */
    private static function valores(Local $local, array $campos): array
    {
        $valores = $local->only($campos);
        foreach (array_intersect(self::HORAS, $campos) as $hora) {
            $valores[$hora] = is_string($valores[$hora]) ? substr($valores[$hora], 0, self::LARGO_DE_UNA_HORA) : null;
        }

        return $valores;
    }

    private static function comprobarReservas(Local $local): void
    {
        $desde = $local->getAttribute('reserva_desde');
        $hasta = $local->getAttribute('reserva_hasta');
        if (($desde === null) !== ($hasta === null) || ($local->getAttribute('recibe_reservas') === true && $desde === null)) {
            throw Problema::de(CodigoDeError::DatosInvalidos, [$desde === null ? 'reserva_desde' : 'reserva_hasta' => 'Escribe la primera y la última hora para reservar.']);
        }
        if ($desde !== null && substr((string) $desde, 0, self::LARGO_DE_UNA_HORA) > substr((string) $hasta, 0, self::LARGO_DE_UNA_HORA)) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['reserva_hasta' => 'Elige una hora posterior a la primera.']);
        }
    }
}
