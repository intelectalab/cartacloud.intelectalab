<?php

namespace Pos\Application\Autorizaciones;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Autorizaciones\ViaDeAutorizacion;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Autorizaciones\Autorizacion;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;

final readonly class RegistrarAutorizacion
{
    public function __construct(private AsignacionesGuardadas $asignaciones) {}

    public function registrar(
        Capacidad $capacidad, int $localId, string $objetoTipo, string $objetoId,
        int $solicitadoPor, int $autorizadoPor, ViaDeAutorizacion $via, ?string $id = null,
    ): Autorizacion {
        return DB::transaction(function () use ($capacidad, $localId, $objetoTipo, $objetoId, $solicitadoPor, $autorizadoPor, $via, $id): Autorizacion {
            $permisos = $this->asignaciones->permisosDe($autorizadoPor);
            if (! $permisos->tiene($capacidad, $localId)) {
                throw Problema::de(CodigoDeError::SinCapacidad);
            }
            if ($solicitadoPor === $autorizadoPor && ! $permisos->puedeAutorizarse($capacidad, $localId)) {
                throw ErrorDeAutorizacion::AutorizacionPropia->problema();
            }
            $autorizacion = Autorizacion::query()->create([
                ...($id === null ? [] : ['id' => $id]),
                'local_id' => $localId, 'capacidad' => $capacidad, 'solicitado_por' => $solicitadoPor, 'autorizado_por' => $autorizadoPor,
                'via' => $via, 'objeto_tipo' => $objetoTipo, 'objeto_id' => $objetoId, 'ocurrido_en' => now('UTC'),
            ]);
            Bitacora::registrar(AccionDeAutorizacion::Registrar, 'autorizacion', $autorizacion->id, [
                'capacidad' => $capacidad->value, 'solicitado_por' => $solicitadoPor, 'autorizado_por' => $autorizadoPor,
                'via' => $via->value, 'objeto_tipo' => $objetoTipo, 'objeto_id' => $objetoId,
            ], $localId);

            return $autorizacion;
        });
    }
}
