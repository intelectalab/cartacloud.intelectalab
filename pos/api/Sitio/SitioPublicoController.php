<?php

namespace Pos\Api\Sitio;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Pos\Infrastructure\Sitio\Documento;

final class SitioPublicoController
{
    public function ver(): JsonResponse
    {
        $documentos = Documento::query()->whereNotNull('publicado')->orderByDesc('publicado_en')->orderByDesc('id')->get()->groupBy('tipo');
        $deTipo = fn (string $tipo): array => array_values(($documentos->get($tipo) ?? collect())->map(self::presentar(...))->all());

        return self::publica([
            'ajustes' => $deTipo('ajustes')[0]['contenido'] ?? null,
            'paginas' => $deTipo('pagina'),
            'articulos' => array_map(fn (array $articulo): array => [...$articulo, 'contenido' => Arr::except($articulo['contenido'], 'secciones')], $deTipo('articulo')),
        ]);
    }

    public function articulo(string $articulo): JsonResponse
    {
        return self::publica(self::presentar(Documento::query()->where('tipo', 'articulo')->where('ruta', "/$articulo")->whereNotNull('publicado')->firstOrFail()));
    }

    /** @param  array<string, mixed>  $datos */
    private static function publica(array $datos): JsonResponse
    {
        return (new JsonResponse($datos))->setPublic()->setMaxAge(60);
    }

    /** @return array{ruta: string, titulo: string, publicado_en: string, contenido: array<string, mixed>} */
    private static function presentar(Documento $documento): array
    {
        return [
            'ruta' => $documento->ruta, 'titulo' => $documento->titulo,
            'publicado_en' => Carbon::parse($documento->publicado_en)->toIso8601ZuluString(), 'contenido' => $documento->publicado ?? [],
        ];
    }
}
