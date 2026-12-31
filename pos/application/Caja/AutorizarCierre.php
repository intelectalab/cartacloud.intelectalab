<?php

namespace Pos\Application\Caja;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\PersonaActual;
use Illuminate\Support\Facades\DB;
use Pos\Application\Autorizaciones\ConfirmarPin;
use Pos\Application\Autorizaciones\RegistrarAutorizacion;
use Pos\Domain\Autorizaciones\ViaDeAutorizacion;
use Pos\Domain\Caja\EstadoDelTurno;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Autorizaciones\Autorizacion;
use Pos\Infrastructure\Caja\TurnoDeCaja;
use Pos\Infrastructure\Caja\TurnosGuardados;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use SensitiveParameter;

final readonly class AutorizarCierre
{
    public function __construct(
        private TurnosGuardados $turnos,
        private AsignacionesGuardadas $asignaciones,
        private RegistrarAutorizacion $registrar,
        private ConfirmarPin $confirmar,
    ) {}

    public function desdeSuDispositivo(string $turnoId, int $solicitadoPor): Autorizacion
    {
        return DB::transaction(function () use ($turnoId, $solicitadoPor): Autorizacion {
            $turno = $this->abierto($turnoId);
            if (! $this->asignaciones->permisosDe($solicitadoPor)->tiene(Capacidad::TurnoCerrar, $turno->local_id)) {
                throw Problema::de(CodigoDeError::DatosInvalidos, ['solicitado_por' => 'Elige a una persona que pueda cerrar turnos en este local.']);
            }

            return $this->registrar($turno, $solicitadoPor, PersonaActual::exigir(), ViaDeAutorizacion::DispositivoPropio);
        });
    }

    public function conPin(string $turnoId, string $id, string $usuario, #[SensitiveParameter] string $pin): Autorizacion
    {
        $solicitadoPor = PersonaActual::exigir();
        $turno = TurnoDeCaja::query()->findOrFail($turnoId);
        $autorizadoPor = $this->confirmar->deQuienEs($usuario, $pin, 'turno_caja', $turno->id, $turno->local_id);

        return DB::transaction(function () use ($turnoId, $id, $solicitadoPor, $autorizadoPor): Autorizacion {
            $turno = $this->abierto($turnoId);
            $repetida = Autorizacion::query()->where([
                'id' => $id, 'objeto_tipo' => 'turno_caja', 'objeto_id' => $turno->id,
                'solicitado_por' => $solicitadoPor, 'autorizado_por' => $autorizadoPor,
            ])->first();

            return $repetida ?? $this->registrar($turno, $solicitadoPor, $autorizadoPor, ViaDeAutorizacion::PinEnDispositivo, $id);
        });
    }

    private function abierto(string $turnoId): TurnoDeCaja
    {
        $turno = $this->turnos->bloquear($turnoId);

        return $turno->estado === EstadoDelTurno::Abierto ? $turno : throw ErrorDeCaja::TurnoYaCerrado->problema();
    }

    private function registrar(TurnoDeCaja $turno, int $solicitadoPor, int $autorizadoPor, ViaDeAutorizacion $via, ?string $id = null): Autorizacion
    {
        return $this->registrar->registrar(
            Capacidad::TurnoCerrarConFaltante, $turno->local_id, 'turno_caja', $turno->id, $solicitadoPor, $autorizadoPor, $via, $id,
        );
    }
}
