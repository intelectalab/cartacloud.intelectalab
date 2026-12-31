<?php

namespace Pos\Api\Canales;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Api\Motivo;
use Pos\Application\Canales\AdministrarEnlaces;
use Pos\Infrastructure\Canales\EnlacePublico;
use Pos\Infrastructure\Configuracion\Ambiente;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Configuracion\Mesa;
use Pos\Infrastructure\Permisos\Local;

final class EnlacesController
{
    public function listar(Request $peticion): JsonResponse
    {
        return self::delLocal($peticion->integer('local_id'));
    }

    public function completar(Request $peticion): JsonResponse
    {
        AdministrarEnlaces::completar($peticion->integer('local_id'));

        return self::delLocal($peticion->integer('local_id'), 201);
    }

    public function renovar(Request $peticion, int $enlace): JsonResponse
    {
        return new JsonResponse(self::presentar(AdministrarEnlaces::renovar($enlace, Motivo::de($peticion))), 201);
    }

    private static function delLocal(int $localId, int $estado = 200): JsonResponse
    {
        $mesas = Mesa::query()->with('ambiente')->where('activa', true)
            ->whereIn('ambiente_id', Ambiente::query()->select('id')->where('local_id', $localId)->where('activo', true))->get()->keyBy('id');
        $enlaces = EnlacePublico::query()->where('local_id', $localId)->whereNull('retirado_en')->orderBy('id')->get()
            ->filter(fn (EnlacePublico $enlace): bool => $enlace->mesa_id === null || $mesas->has($enlace->mesa_id));

        $empresa = Empresa::actual();

        return new JsonResponse([
            'empresa' => $empresa->nombre_comercial ?? $empresa->razon_social,
            'carta_publica' => (bool) Local::query()->findOrFail($localId)->getAttribute('carta_publica'),
            'mesas_sin_codigo' => $mesas->count() - $enlaces->whereNotNull('mesa_id')->count(),
            'enlaces' => array_values($enlaces->map(fn (EnlacePublico $enlace): array => self::presentar($enlace, $mesas[$enlace->mesa_id ?? 0] ?? null))->all()),
        ], $estado);
    }

    /** @return array<string, mixed> */
    private static function presentar(EnlacePublico $enlace, ?Mesa $mesa = null): array
    {
        $mesa ??= $enlace->mesa_id === null ? null : Mesa::query()->findOrFail($enlace->mesa_id);
        $ruta = $enlace->tipo === 'listos' ? 'listos' : 'c';

        return [
            'id' => $enlace->id, 'tipo' => $enlace->tipo, 'mesa_id' => $enlace->mesa_id, 'mesa' => $mesa?->getAttribute('numero'),
            'ambiente' => $mesa?->ambiente->getAttribute('nombre'),
            'direccion' => config()->string('canales.direccion_publica')."/$ruta/$enlace->codigo",
        ];
    }
}
