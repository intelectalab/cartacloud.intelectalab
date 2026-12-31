<?php

namespace Pos\Application\Cadena;

use Closure;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Application\Permisos\Autoridad;
use Pos\Domain\Cadena\ItemDeLista;
use Pos\Domain\Cadena\MomentoDeLista;
use Pos\Domain\Cadena\RespuestaDeItem;
use Pos\Domain\Cadena\RevisionDeLista;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Cadena\Ejecucion;
use Pos\Infrastructure\Cadena\ItemDePlantilla;
use Pos\Infrastructure\Cadena\Plantilla;
use Pos\Infrastructure\Cadena\Respuesta;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;

final readonly class LlenarLista
{
    public function __construct(private AsignacionesGuardadas $asignaciones) {}

    public function empezar(int $localId, int $plantillaId): Ejecucion
    {
        return DB::transaction(function () use ($localId, $plantillaId): Ejecucion {
            $plantilla = Plantilla::query()->whereKey($plantillaId)->lockForUpdate()->first() ?? throw Problema::de(CodigoDeError::RelacionInvalida);
            $this->exigirPermiso($plantilla, $localId);
            if (! $plantilla->activa) {
                throw ErrorDeCadena::ListaArchivada->problema();
            }
            $enCurso = Ejecucion::query()->where('local_id', $localId)->where('plantilla_id', $plantillaId)->whereNull('firmado_en')->whereNull('anulada_en')->value('id');
            if ($enCurso !== null) {
                throw ErrorDeCadena::ListaEnCurso->problema(['ejecucion_id' => $enCurso]);
            }
            $ejecucion = Ejecucion::query()->create([
                'id' => (string) Str::uuid(), 'local_id' => $localId, 'plantilla_id' => $plantillaId, 'usuario_id' => PersonaActual::exigir(),
                'iniciado_en' => DB::raw('now()'),
                'items' => ItemDePlantilla::query()->where('plantilla_id', $plantillaId)->whereNull('retirado_en')->orderBy('orden')->orderBy('id')->pluck('id')->all(),
            ]);
            Bitacora::registrar(AccionDeCadena::EmpezarLista, 'lista_llenada', $ejecucion->id, ['nombre' => $plantilla->nombre], $localId);

            return $ejecucion->refresh();
        });
    }

    /** @param  array{cumple: bool, comentario?: string|null, foto?: string|null}  $datos */
    public function responder(string $id, int $itemId, array $datos): void
    {
        $this->enCurso($id, function (Ejecucion $ejecucion) use ($itemId, $datos): void {
            if (! in_array($itemId, $ejecucion->items, true)) {
                throw Problema::de(CodigoDeError::RelacionInvalida);
            }
            $cambios = [
                'cumple' => $datos['cumple'], 'respondido_por' => PersonaActual::exigir(), 'respondido_en' => now()->toIso8601String(),
                ...(array_key_exists('comentario', $datos) ? ['comentario' => $datos['comentario']] : []),
                ...(array_key_exists('foto', $datos) ? ['foto_url' => $datos['foto']] : []),
            ];
            Respuesta::query()->upsert(
                [['tenant_id' => Tenancy::actual(), 'ejecucion_id' => $ejecucion->id, 'item_id' => $itemId, ...$cambios]],
                ['tenant_id', 'ejecucion_id', 'item_id'],
                array_keys($cambios),
            );
            Bitacora::registrar(AccionDeCadena::ResponderLista, 'lista_llenada', $ejecucion->id, [
                'item_id' => $itemId, 'cumple' => $datos['cumple'], 'con_foto' => ($datos['foto'] ?? null) !== null,
            ], $ejecucion->local_id);
        });
    }

    public function firmar(string $id): void
    {
        $this->enCurso($id, function (Ejecucion $ejecucion, Plantilla $plantilla): void {
            $revision = self::revisar($ejecucion, MomentoDeLista::from($plantilla->momento));
            $faltan = $revision->faltan();
            if ($faltan !== []) {
                throw ErrorDeCadena::FaltanObligatorios->problema(['items' => $faltan]);
            }
            $puntaje = $revision->puntajeBp();
            Ejecucion::query()->whereKey($ejecucion->id)->update(['firmado_en' => DB::raw('now()'), 'firmado_por' => PersonaActual::exigir(), 'puntaje_bp' => $puntaje]);
            Bitacora::registrar(AccionDeCadena::FirmarLista, 'lista_llenada', $ejecucion->id, ['nombre' => $plantilla->nombre, 'puntaje_bp' => $puntaje], $ejecucion->local_id);
        });
    }

    public function anular(string $id, string $motivo): void
    {
        $this->enCurso($id, function (Ejecucion $ejecucion, Plantilla $plantilla) use ($motivo): void {
            Ejecucion::query()->whereKey($ejecucion->id)->update(['anulada_en' => DB::raw('now()'), 'anulada_por' => PersonaActual::exigir(), 'anulada_motivo' => $motivo]);
            Bitacora::registrar(AccionDeCadena::AnularLista, 'lista_llenada', $ejecucion->id, ['nombre' => $plantilla->nombre, 'motivo' => $motivo], $ejecucion->local_id);
        });
    }

    public static function revisar(Ejecucion $ejecucion, MomentoDeLista $momento): RevisionDeLista
    {
        $items = ItemDePlantilla::query()->whereKey($ejecucion->items)->get()
            ->map(fn (ItemDePlantilla $item): ItemDeLista => new ItemDeLista($item->id, $item->obligatorio, $item->exige_foto, $item->peso));
        $respuestas = [];
        foreach (Respuesta::query()->where('ejecucion_id', $ejecucion->id)->get(['item_id', 'cumple', DB::raw('foto_url is not null as con_foto')]) as $respuesta) {
            $respuestas[$respuesta->item_id] = new RespuestaDeItem($respuesta->cumple, $respuesta->getAttribute('con_foto') === true);
        }

        return new RevisionDeLista($momento, array_values($items->all()), $respuestas);
    }

    /** @param  Closure(Ejecucion, Plantilla): void  $accion */
    private function enCurso(string $id, Closure $accion): void
    {
        DB::transaction(function () use ($id, $accion): void {
            $ejecucion = Ejecucion::query()->lockForUpdate()->findOrFail($id);
            $plantilla = Plantilla::query()->findOrFail($ejecucion->plantilla_id);
            $this->exigirPermiso($plantilla, $ejecucion->local_id);
            if ($ejecucion->firmado_en !== null || $ejecucion->anulada_en !== null) {
                throw ErrorDeCadena::ListaFirmada->problema();
            }
            $accion($ejecucion, $plantilla);
        });
    }

    private function exigirPermiso(Plantilla $plantilla, int $localId): void
    {
        Autoridad::actual($this->asignaciones)->exigir(
            $plantilla->momento === MomentoDeLista::Auditoria->value ? Capacidad::ConfiguracionEditar : Capacidad::TurnoCerrar,
            $localId,
        );
    }
}
