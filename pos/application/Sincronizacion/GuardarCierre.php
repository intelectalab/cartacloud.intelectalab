<?php

namespace Pos\Application\Sincronizacion;

use Core\Audit\Bitacora;
use Illuminate\Validation\Rule;
use Pos\Domain\Caja\Arqueo;
use Pos\Domain\Caja\EstadoDelTurno;
use Pos\Domain\Caja\FormaDePago;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Sincronizacion\MotivoDeRechazo;
use Pos\Infrastructure\Caja\TurnosGuardados;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Pos\Infrastructure\Sincronizacion\BandejaDeRevision;
use Pos\Infrastructure\Sincronizacion\TipoDeRevision;

final readonly class GuardarCierre implements Manejador
{
    public function __construct(
        private TurnosDelEquipo $turnos,
        private TurnosGuardados $guardados,
        private AsignacionesGuardadas $asignaciones,
    ) {}

    public function guardar(OperacionDelEquipo $operacion): array
    {
        $datos = $operacion->validate([
            'turno_id' => ['required', 'uuid'],
            'cerrado_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'declaraciones' => ['required', 'list', 'min:1', 'max:50'],
            'declaraciones.*.id' => ['required', 'uuid', 'distinct:ignore_case'],
            'declaraciones.*.declarado_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'declaraciones.*.declarado_por' => ['required', 'integer:strict', 'min:1'],
            'declaraciones.*.autorizacion_id' => ['nullable', 'uuid'],
            'declaraciones.*.detalle' => ['required', 'list', 'max:20'],
            'declaraciones.*.detalle.*.forma_pago' => ['required', Rule::enum(FormaDePago::class)],
            'declaraciones.*.detalle.*.declarado_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'declaraciones.*.detalle.*.esperado_cent' => ['nullable', 'integer:strict'],
        ]);
        $turno = $this->turnos->bloquear($operacion, $datos['turno_id']);
        if (TurnosDelEquipo::estaCerrado($turno)) {
            throw new OperacionRechazada(MotivoDeRechazo::TurnoYaCerrado);
        }
        $esperado = $this->guardados->esperado($turno);
        $previas = $this->guardados->declaracionesDe($turno);
        $arqueo = null;
        $ultima = [];
        foreach ($datos['declaraciones'] as $posicion => $declaracion) {
            $numero = $previas + $posicion + 1;
            if ($numero > 1 && ! isset($declaracion['autorizacion_id'])) {
                throw OperacionRechazada::porDatos(["declaraciones.$posicion.autorizacion_id" => 'Desde el segundo conteo hace falta una autorización.']);
            }
            $arqueo = Arqueo::comparar($esperado, array_column($declaracion['detalle'], 'declarado_cent', 'forma_pago'));
            $this->guardados->guardarDeclaracion(
                $turno, $numero, $arqueo, $declaracion['declarado_por'], $declaracion['autorizacion_id'] ?? null, $declaracion['id'], $declaracion['declarado_en'],
            );
            $ultima = $declaracion;
        }
        if ($arqueo === null) {
            throw new OperacionRechazada(MotivoDeRechazo::DatosInvalidos);
        }
        $autorizacionId = $ultima['autorizacion_id'] ?? null;
        $this->guardados->cerrar($turno, EstadoDelTurno::Cerrado, $arqueo, $operacion->personaId(), $autorizacionId, $datos['cerrado_en']);

        $localId = $operacion->dispositivo->local_id;
        $mostrado = array_filter(array_column($ultima['detalle'], 'esperado_cent', 'forma_pago'), is_int(...));
        if (array_diff_assoc($mostrado, $esperado) !== []) {
            BandejaDeRevision::anotar(TipoDeRevision::CalculoDifiere, $localId, 'turno_caja', $turno->id, ['mostrado' => $mostrado, 'esperado' => $esperado]);
        }
        $this->turnos->revisarPermiso($operacion, Capacidad::TurnoCerrar, 'turno_caja', $turno->id);
        if ($arqueo->faltanteCent() > $this->asignaciones->permisosDe($operacion->personaId())->topesEn($localId)->faltanteCent
            && ! $this->turnos->autoriza(Capacidad::TurnoCerrarConFaltante, $localId, $autorizacionId)) {
            BandejaDeRevision::anotar(TipoDeRevision::SinPermiso, $localId, 'turno_caja', $turno->id, [
                'capacidad' => Capacidad::TurnoCerrarConFaltante->value, 'usuario_id' => $operacion->personaId(), 'faltante_cent' => $arqueo->faltanteCent(),
            ]);
        }
        Bitacora::registrar(AccionDeSincronizacion::CerrarTurno, 'turno_caja', $turno->id, [
            'declaracion' => $previas + count($datos['declaraciones']), 'diferencia_cent' => $arqueo->diferenciaCent, 'autorizacion_id' => $autorizacionId,
        ], $localId);

        return ['turno_id' => $turno->id, 'esperado_cent' => $arqueo->esperadoCent, 'declarado_cent' => $arqueo->declaradoCent, 'diferencia_cent' => $arqueo->diferenciaCent];
    }
}
