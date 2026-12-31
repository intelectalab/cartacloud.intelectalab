<?php

namespace Pos\Application\Sincronizacion;

use Pos\Domain\Caja\EstadoDelTurno;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Sincronizacion\MotivoDeRechazo;
use Pos\Infrastructure\Autorizaciones\Autorizacion;
use Pos\Infrastructure\Caja\TurnoDeCaja;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Pos\Infrastructure\Sincronizacion\BandejaDeRevision;
use Pos\Infrastructure\Sincronizacion\TipoDeRevision;

final readonly class TurnosDelEquipo
{
    public function __construct(private AsignacionesGuardadas $asignaciones) {}

    public function bloquear(OperacionDelEquipo $operacion, string $turnoId): TurnoDeCaja
    {
        return TurnoDeCaja::query()->whereKey($turnoId)->where('caja_id', $operacion->dispositivo->caja_id)->lockForUpdate()->first()
            ?? throw new OperacionRechazada(MotivoDeRechazo::TurnoNoEncontrado);
    }

    public static function estaCerrado(TurnoDeCaja $turno): bool
    {
        return $turno->estado === EstadoDelTurno::Cerrado;
    }

    public function revisarQueSigaAbierto(OperacionDelEquipo $operacion, TurnoDeCaja $turno, string $objeto, string $objetoId): void
    {
        if (self::estaCerrado($turno)) {
            BandejaDeRevision::anotar(TipoDeRevision::FueraDeTurno, $operacion->dispositivo->local_id, $objeto, $objetoId, ['turno_id' => $turno->id]);
        }
    }

    public function revisarPermiso(OperacionDelEquipo $operacion, Capacidad $capacidad, string $objeto, string $objetoId, ?string $autorizacionId = null): void
    {
        $localId = $operacion->dispositivo->local_id;
        if ($this->asignaciones->permisosDe($operacion->personaId())->tiene($capacidad, $localId) || $this->autoriza($capacidad, $localId, $autorizacionId)) {
            return;
        }
        BandejaDeRevision::anotar(TipoDeRevision::SinPermiso, $localId, $objeto, $objetoId, [
            'capacidad' => $capacidad->value, 'usuario_id' => $operacion->personaId(), 'autorizacion_id' => $autorizacionId,
        ]);
    }

    public function autoriza(Capacidad $capacidad, int $localId, ?string $autorizacionId): bool
    {
        $autorizacion = $autorizacionId === null ? null : Autorizacion::query()->whereKey($autorizacionId)
            ->where('local_id', $localId)->where('capacidad', $capacidad->value)->first();

        return $autorizacion !== null && $this->asignaciones->permisosDe($autorizacion->autorizado_por)->tiene($capacidad, $localId);
    }
}
