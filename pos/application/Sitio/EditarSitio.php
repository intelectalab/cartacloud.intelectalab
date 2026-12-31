<?php

namespace Pos\Application\Sitio;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\Interno\EquipoInterno;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Sitio\ContenidoDelSitio;
use Pos\Infrastructure\Sitio\Documento;

final class EditarSitio
{
    /** @param  array<string, mixed>  $contenido */
    public static function crear(string $tipo, string $ruta, string $titulo, array $contenido): Documento
    {
        self::revisar($tipo, $contenido);

        return DB::transaction(function () use ($tipo, $ruta, $titulo, $contenido): Documento {
            $documento = Documento::query()->create(['tipo' => $tipo, 'ruta' => $ruta, 'titulo' => $titulo, 'borrador' => $contenido]);
            self::anotar($documento, 'crear');

            return $documento->refresh();
        });
    }

    /** @param  array<string, mixed>|null  $contenido */
    public static function guardar(int $id, ?string $ruta, ?string $titulo, ?array $contenido): Documento
    {
        return DB::transaction(function () use ($id, $ruta, $titulo, $contenido): Documento {
            $documento = Documento::query()->lockForUpdate()->findOrFail($id);
            if ($contenido !== null) {
                self::revisar($documento->tipo, $contenido);
                $documento->borrador = $contenido;
            }
            if ($ruta !== null && $ruta !== $documento->ruta && ($documento->tipo === 'ajustes' || $documento->ruta === '/')) {
                throw Problema::de(CodigoDeError::DatosInvalidos, ['ruta' => 'La dirección de esta página no se puede cambiar.']);
            }
            $documento->fill(array_filter(['ruta' => $ruta, 'titulo' => $titulo], fn (?string $valor): bool => $valor !== null));
            $documento->setAttribute('cambiado_en', DB::raw('now()'));
            $documento->save();
            self::anotar($documento, 'guardar');

            return $documento->refresh();
        });
    }

    public static function cambiarEstado(int $id, string $accion, ?string $motivo): Documento
    {
        return DB::transaction(function () use ($id, $accion, $motivo): Documento {
            $documento = Documento::query()->lockForUpdate()->findOrFail($id);
            $esFija = $documento->tipo === 'ajustes' || $documento->ruta === '/';
            if ($esFija && in_array($accion, ['retirar', 'archivar'], true)) {
                throw Problema::de(CodigoDeError::DatosInvalidos, ['accion' => 'El sitio no puede quedarse sin su inicio ni sin sus ajustes.']);
            }
            if ($documento->archivado_en !== null && $accion !== 'recuperar') {
                throw Problema::de(CodigoDeError::DatosInvalidos, ['accion' => 'Recupera esta página antes de cambiarla.']);
            }
            $documento->forceFill(match ($accion) {
                'publicar' => ['publicado' => $documento->borrador, 'publicado_en' => DB::raw('now()')],
                'archivar' => ['publicado' => null, 'publicado_en' => null, 'archivado_en' => DB::raw('now()')],
                'recuperar' => ['archivado_en' => null],
                default => ['publicado' => null, 'publicado_en' => null],
            })->save();
            self::anotar($documento, $accion, $motivo, $accion === 'publicar');

            return $documento->refresh();
        });
    }

    /** @param  array<string, mixed>  $contenido */
    private static function revisar(string $tipo, array $contenido): void
    {
        $problema = ContenidoDelSitio::problema($tipo, $contenido);
        if ($problema !== null) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['contenido' => $problema]);
        }
    }

    private static function anotar(Documento $documento, string $accion, ?string $motivo = null, bool $conContenido = false): void
    {
        DB::table('sitio_cambio')->insert([
            'documento_id' => $documento->id, 'operador_id' => EquipoInterno::id(), 'accion' => $accion, 'motivo' => $motivo,
            'contenido' => $conContenido ? json_encode($documento->borrador, JSON_THROW_ON_ERROR) : null,
        ]);
    }
}
