<?php

namespace Pos\Api\Interno;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Pos\Application\Sitio\EditarSitio;
use Pos\Infrastructure\Sitio\Documento;

final class SitioController
{
    private const string RUTA = '~^/([a-z0-9-]+(/[a-z0-9-]+)*)?$~';

    public function listar(): JsonResponse
    {
        return new JsonResponse(['datos' => Documento::query()->orderBy('tipo')->orderBy('ruta')->get()->map(self::resumen(...))->all()]);
    }

    public function ver(int $documento): JsonResponse
    {
        return self::ficha(Documento::query()->findOrFail($documento));
    }

    public function crear(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'tipo' => ['required', 'string', 'in:pagina,articulo'],
            'ruta' => ['required', 'string', 'max:120', 'regex:'.self::RUTA],
            'titulo' => ['required', 'string', 'max:160'],
            'contenido' => ['required', 'array'],
        ]);

        return self::ficha(EditarSitio::crear(
            $peticion->string('tipo')->value(), $peticion->string('ruta')->value(), $peticion->string('titulo')->value(), (array) $peticion->input('contenido'),
        ), 201);
    }

    public function guardar(Request $peticion, int $documento): JsonResponse
    {
        $datos = $peticion->validate([
            'ruta' => ['sometimes', 'required', 'string', 'max:120', 'regex:'.self::RUTA],
            'titulo' => ['sometimes', 'required', 'string', 'max:160'],
            'contenido' => ['sometimes', 'required', 'array'],
        ]);

        return self::ficha(EditarSitio::guardar($documento, $datos['ruta'] ?? null, $datos['titulo'] ?? null, isset($datos['contenido']) ? (array) $peticion->input('contenido') : null));
    }

    public function cambiarEstado(Request $peticion, int $documento): JsonResponse
    {
        $peticion->validate([
            'accion' => ['required', 'string', 'in:publicar,retirar,archivar,recuperar'],
            'motivo' => ['nullable', 'required_if:accion,archivar', 'string', 'max:300'],
        ]);

        return self::ficha(EditarSitio::cambiarEstado($documento, $peticion->string('accion')->value(), $peticion->filled('motivo') ? $peticion->string('motivo')->value() : null));
    }

    private static function ficha(Documento $documento, int $estado = 200): JsonResponse
    {
        return new JsonResponse([
            ...self::resumen($documento),
            'contenido' => $documento->borrador,
            'historial' => DB::table('sitio_cambio')->leftJoin('nucleo.operador', 'operador.id', '=', 'sitio_cambio.operador_id')
                ->where('documento_id', $documento->id)->orderByDesc('sitio_cambio.id')->limit(20)
                ->get(['sitio_cambio.id', 'accion', 'motivo', 'operador.nombre as quien', 'sitio_cambio.creado_en'])
                ->map(fn (object $cambio): array => [...(array) $cambio, 'creado_en' => self::fecha($cambio->creado_en)])->all(),
        ], $estado);
    }

    /** @return array<string, mixed> */
    private static function resumen(Documento $documento): array
    {
        return [
            ...$documento->only(['id', 'tipo', 'ruta', 'titulo']),
            'estado' => match (true) {
                $documento->archivado_en !== null => 'archivado',
                $documento->publicado === null => 'borrador',
                $documento->publicado == $documento->borrador => 'publicado',
                default => 'con_cambios',
            },
            'publicado_en' => self::fecha($documento->publicado_en),
            'cambiado_en' => self::fecha($documento->cambiado_en),
        ];
    }

    private static function fecha(?string $fecha): ?string
    {
        return $fecha === null ? null : Carbon::parse($fecha)->toIso8601ZuluString();
    }
}
