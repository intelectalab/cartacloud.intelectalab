<?php

namespace Pos\Application\Caja;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Core\Auth\PersonaActual;
use Illuminate\Support\Facades\DB;
use Pos\Application\Autorizaciones\ErrorDeAutorizacion;
use Pos\Domain\Caja\Arqueo;
use Pos\Domain\Caja\CajaInvalida;
use Pos\Domain\Caja\CierreDeTurno;
use Pos\Domain\Caja\EstadoDelTurno;
use Pos\Domain\Caja\MotivoDeCaja;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Caja\TurnoDeCaja;
use Pos\Infrastructure\Caja\TurnosGuardados;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;

final readonly class CerrarTurno
{
    public function __construct(private TurnosGuardados $turnos, private AsignacionesGuardadas $asignaciones) {}

    /** @param  array<string, int>  $declarado */
    public function cerrar(string $turnoId, array $declarado, int $colaPendiente, ?string $autorizacionId): ResultadoDelCierre
    {
        return DB::transaction(function () use ($turnoId, $declarado, $colaPendiente, $autorizacionId): ResultadoDelCierre {
            $personaId = PersonaActual::exigir();
            $turno = $this->turnos->bloquear($turnoId);
            if ($turno->estado !== EstadoDelTurno::Abierto) {
                throw ErrorDeCaja::TurnoYaCerrado->problema();
            }
            $previos = CierreDeTurno::impedimentosPrevios($this->turnos->cuentasPorCobrar($turno), $colaPendiente, hayRed: true);
            if ($previos->impedimentos !== []) {
                throw CierreRechazado::porPendientes($previos);
            }
            $this->exigirAutorizacionValida($turno, $autorizacionId, $personaId);

            $previas = $this->turnos->declaracionesDe($turno);
            $revision = CierreDeTurno::revisar(
                $previos,
                self::comparar($this->turnos->esperado($turno), $declarado),
                $previas,
                $this->asignaciones->permisosDe($personaId)->topesEn($turno->local_id)->faltanteCent,
                autorizado: $autorizacionId !== null,
                hayRed: true,
            );
            $arqueo = $revision->arqueo ?? throw CierreRechazado::porSegundaDeclaracion();

            $numero = $previas + 1;
            $this->turnos->guardarDeclaracion($turno, $numero, $arqueo, $personaId, $autorizacionId);
            $cierra = $revision->estado !== EstadoDelTurno::Abierto;
            if ($cierra) {
                $this->turnos->cerrar($turno, $revision->estado, $arqueo, $personaId, $autorizacionId);
            }
            Bitacora::registrar($cierra ? AccionDeCaja::CerrarTurno : AccionDeCaja::DeclararArqueo, 'turno_caja', $turno->id, [
                'declaracion' => $numero, 'diferencia_cent' => $arqueo->diferenciaCent, 'autorizacion_id' => $autorizacionId,
            ], $turno->local_id);

            return new ResultadoDelCierre($revision->estado, $revision->impedimentos, $numero, $arqueo);
        });
    }

    private function exigirAutorizacionValida(TurnoDeCaja $turno, ?string $autorizacionId, int $cierra): void
    {
        if ($autorizacionId === null) {
            return;
        }
        $quien = $this->turnos->quienAutorizo($turno, $autorizacionId);
        $permisos = $this->asignaciones->permisosDe($quien ?? 0);
        if ($quien === null || ! $permisos->tiene(Capacidad::TurnoCerrarConFaltante, $turno->local_id)) {
            throw Problema::de(CodigoDeError::DatosInvalidos, [
                'autorizacion_id' => 'Esta autorización no sirve para cerrar este turno. Pide una nueva a tu supervisor.',
            ]);
        }
        if ($quien === $cierra && ! $permisos->puedeAutorizarse(Capacidad::TurnoCerrarConFaltante, $turno->local_id)) {
            throw ErrorDeAutorizacion::AutorizacionPropia->problema();
        }
    }

    /**
     * @param  array<string, int>  $esperado
     * @param  array<string, int>  $declarado
     */
    private static function comparar(array $esperado, array $declarado): Arqueo
    {
        try {
            return Arqueo::comparar($esperado, $declarado);
        } catch (CajaInvalida $error) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['declarado' => match ($error->motivo) {
                MotivoDeCaja::FormaSinDeclarar => 'Declara todas las formas de pago. Escribe 0 en las que no tengan dinero.',
                MotivoDeCaja::FormaNoSeDeclara => 'Quita las formas de pago que no se declaran, como cortesía.',
                default => throw $error,
            }]);
        }
    }
}
