<?php

namespace Pos\Api\Nodo;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Pos\Application\Nodo\AdministrarNodos;
use Pos\Application\Nodo\AtenderAlNodo;
use Pos\Application\Nodo\RecibirComandas;
use Pos\Application\Sincronizacion\OperacionDelEquipo;

final class NodoController
{
    public function registrar(Request $peticion): JsonResponse
    {
        self::contarIntento((string) $peticion->ip());
        $peticion->validate([
            'codigo_enlace' => ['required', 'string', 'max:40'],
            'version' => ['required', 'string', 'max:40'],
        ]);

        return new JsonResponse(AdministrarNodos::registrar($peticion->string('codigo_enlace')->value(), $peticion->string('version')->value()), 201);
    }

    public function contactar(Request $peticion, AtenderAlNodo $atender): JsonResponse
    {
        /** @var array{version: string, ip_local?: string|null, marca?: string|null, impresoras: list<array{id: int, estado: string}>, impresoras_del_sistema: list<string>, resultados: list<array{orden_id: string, estado: string, detalle?: string|null}>} $datos */
        $datos = $peticion->validate([
            'version' => ['required', 'string', 'max:40'],
            'ip_local' => ['nullable', 'ipv4'],
            'marca' => ['nullable', 'string', 'max:64'],
            'impresoras' => ['present', 'list', 'max:100'],
            'impresoras.*.id' => ['required', 'integer:strict', 'min:1'],
            'impresoras.*.estado' => ['required', 'in:sin_comprobar,lista,sin_papel,abierta,sin_respuesta'],
            'impresoras_del_sistema' => ['present', 'list', 'max:100'],
            'impresoras_del_sistema.*' => ['string', 'max:260'],
            'resultados' => ['present', 'list', 'max:100'],
            'resultados.*.orden_id' => ['required', 'uuid'],
            'resultados.*.estado' => ['required', 'in:impreso,error,incierto'],
            'resultados.*.detalle' => ['nullable', 'string', 'max:500'],
        ]);

        return new JsonResponse($atender->contacto(ExigirNodo::de($peticion), $datos));
    }

    public function recibir(Request $peticion, RecibirComandas $recibir): JsonResponse
    {
        /** @var array{comandas: list<mixed>, impresiones: list<array{trabajo_id: string, comanda_id: string, intento: int, impresora_id?: int|null, resultado: string, error?: string|null, ocurrido_en: string}>} $datos */
        $datos = $peticion->validate([
            'comandas' => ['present', 'list', 'max:100'],
            'impresiones' => ['present', 'list', 'max:100'],
            'impresiones.*.trabajo_id' => ['required', 'uuid'],
            'impresiones.*.comanda_id' => ['required', 'uuid'],
            'impresiones.*.intento' => ['required', 'integer:strict', 'min:1'],
            'impresiones.*.impresora_id' => ['nullable', 'integer:strict', 'min:1'],
            'impresiones.*.resultado' => ['required', 'in:impresa,error,reintento_otra'],
            'impresiones.*.error' => ['nullable', 'string', 'max:500'],
            'impresiones.*.ocurrido_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
        ]);

        return new JsonResponse($recibir->guardar(ExigirNodo::de($peticion), $datos['comandas'], $datos['impresiones']));
    }

    private static function contarIntento(string $ip): void
    {
        $clave = "registro-de-nodo:$ip";
        if (RateLimiter::tooManyAttempts($clave, config()->integer('dispositivos.intentos_de_registro'))) {
            throw Problema::de(CodigoDeError::DemasiadosIntentos)->conCabeceras(['Retry-After' => (string) RateLimiter::availableIn($clave)]);
        }
        RateLimiter::hit($clave, config()->integer('acceso.minutos_de_bloqueo') * 60);
    }
}
