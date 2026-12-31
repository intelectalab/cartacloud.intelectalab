<?php

namespace Pos\Application\Sincronizacion;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Illuminate\Support\Facades\DB;
use Pos\Application\Permisos\Autoridad;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Pos\Infrastructure\Sincronizacion\Revision;

final readonly class ResolverRevision
{
    public function __construct(private AsignacionesGuardadas $asignaciones) {}

    public function resolver(int $id, string $nota): void
    {
        $nota = trim($nota);
        if ($nota === '') {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['nota' => 'Escribe qué revisaste.']);
        }
        DB::transaction(function () use ($id, $nota): void {
            $revision = Revision::query()->lockForUpdate()->findOrFail($id);
            $quien = Autoridad::actual($this->asignaciones);
            $quien->exigir(Capacidad::ReporteOperativo, $revision->local_id);
            if ($revision->resuelto_en !== null) {
                throw ErrorDeRevision::YaResuelta->problema();
            }
            Revision::query()->whereKey($id)->update(['resuelto_por' => $quien->personaId, 'resuelto_en' => DB::raw('now()'), 'nota' => $nota]);
            Bitacora::registrar(AccionDeRevision::Resolver, 'bandeja_revision', $id, [
                'tipo' => $revision->tipo, 'referencia_tipo' => $revision->referencia_tipo, 'referencia_id' => $revision->referencia_id, 'nota' => $nota,
            ], $revision->local_id);
        });
    }
}
