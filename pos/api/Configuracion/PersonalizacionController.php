<?php

namespace Pos\Api\Configuracion;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Application\Configuracion\Personalizar;
use Pos\Infrastructure\Configuracion\Personalizacion;

final class PersonalizacionController
{
    public const array SECCIONES = ['marca', 'colores', 'portal', 'legales', 'mensajes', 'documentos', 'vocabulario'];

    public function ver(Request $peticion): JsonResponse
    {
        return self::mostrar(basename($peticion->path()));
    }

    public function marca(Request $peticion): JsonResponse
    {
        return self::guardar('marca', $peticion->validate([
            'nombre' => ['sometimes', 'nullable', 'string', 'max:60'],
            'logo_claro' => ['sometimes', 'nullable', new ImagenIncrustada],
            'logo_oscuro' => ['sometimes', 'nullable', new ImagenIncrustada],
            'favicon' => ['sometimes', 'nullable', new ImagenIncrustada],
            'letra' => ['sometimes', 'nullable', 'in:poppins,inter,nunito,montserrat'],
        ]));
    }

    public function colores(Request $peticion): JsonResponse
    {
        return self::guardar('colores', $peticion->validate([
            'principal' => ['sometimes', 'nullable', 'regex:/^#[0-9a-f]{6}\z/i'],
            'acento' => ['sometimes', 'nullable', 'regex:/^#[0-9a-f]{6}\z/i'],
            'menu' => ['sometimes', 'nullable', 'regex:/^#[0-9a-f]{6}\z/i'],
        ]));
    }

    public function portal(Request $peticion): JsonResponse
    {
        return self::guardar('portal', $peticion->validate([
            'titulo' => ['sometimes', 'nullable', 'string', 'max:80'],
            'texto' => ['sometimes', 'nullable', 'string', 'max:400'],
            'horario' => ['sometimes', 'nullable', 'string', 'max:160'],
        ]));
    }

    public function legales(Request $peticion): JsonResponse
    {
        return self::guardar('legales', $peticion->validate([
            'terminos' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'privacidad' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'cambios' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]));
    }

    public function mensajes(Request $peticion): JsonResponse
    {
        return self::guardar('mensajes', $peticion->validate([
            'mensaje_comprobante' => ['sometimes', 'nullable', 'string', 'max:500'],
            'mensaje_reserva' => ['sometimes', 'nullable', 'string', 'max:500'],
            'mensaje_cotizacion' => ['sometimes', 'nullable', 'string', 'max:500'],
            'firma_correo' => ['sometimes', 'nullable', 'string', 'max:160'],
        ]));
    }

    public function documentos(Request $peticion): JsonResponse
    {
        return self::guardar('documentos', $peticion->validate([
            'prefijo_cotizacion' => ['sometimes', 'nullable', 'regex:/^[A-Z]{2,5}\z/'],
            'pie_documento' => ['sometimes', 'nullable', 'string', 'max:300'],
        ]));
    }

    public function vocabulario(Request $peticion): JsonResponse
    {
        return self::guardar('vocabulario', $peticion->validate([
            'trato' => ['sometimes', 'nullable', 'in:cliente,comensal'],
        ]));
    }

    /** @param  array<string, string|null>  $valores */
    private static function guardar(string $seccion, array $valores): JsonResponse
    {
        Personalizar::guardar($seccion, $valores);

        return self::mostrar($seccion);
    }

    private static function mostrar(string $seccion): JsonResponse
    {
        return new JsonResponse((object) Personalizacion::de($seccion));
    }
}
