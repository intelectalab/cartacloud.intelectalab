<?php

namespace Pos\Application\Sincronizacion;

use Core\Audit\Bitacora;
use DateTimeImmutable;
use Pos\Domain\Caja\DiaOperativo;
use Pos\Domain\Caja\EstadoDelTurno;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Sincronizacion\MotivoDeRechazo;
use Pos\Infrastructure\Caja\TurnoDeCaja;
use Pos\Infrastructure\Configuracion\Caja;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Sincronizacion\BandejaDeRevision;
use Pos\Infrastructure\Sincronizacion\TipoDeRevision;

final readonly class GuardarApertura implements Manejador
{
    public function __construct(private TurnosDelEquipo $turnos) {}

    public function guardar(OperacionDelEquipo $operacion): array
    {
        $datos = $operacion->validate([
            'turno_id' => ['required', 'uuid'],
            'dia_operativo' => ['required', 'date_format:Y-m-d'],
            'abierto_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'fondo_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
        ]);
        $equipo = $operacion->dispositivo;
        $fecha = DiaOperativo::fechaDeEmision(new DateTimeImmutable($datos['abierto_en']), Calendario::ZONA);
        if (! in_array($datos['dia_operativo'], [$fecha, (new DateTimeImmutable($fecha))->modify('-1 day')->format('Y-m-d')], true)) {
            throw OperacionRechazada::porDatos(['dia_operativo' => 'El día no corresponde a la hora en que se abrió el turno.']);
        }
        Caja::query()->lockForUpdate()->findOrFail($equipo->caja_id);
        if (TurnoDeCaja::query()->whereKey($datos['turno_id'])->exists()) {
            throw new OperacionRechazada(MotivoDeRechazo::YaRegistrado);
        }
        $abierto = TurnoDeCaja::query()->where('caja_id', $equipo->caja_id)->where('estado', EstadoDelTurno::Abierto->value)->first();
        if ($abierto?->getAttribute('dispositivo_id') === $equipo->id) {
            throw new OperacionRechazada(MotivoDeRechazo::TurnoYaAbierto);
        }
        TurnoDeCaja::query()->create([
            'id' => $datos['turno_id'], 'local_id' => $equipo->local_id, 'caja_id' => $equipo->caja_id, 'dispositivo_id' => $equipo->id,
            'dia_operativo' => $datos['dia_operativo'], 'abierto_por' => $operacion->personaId(), 'abierto_en' => $datos['abierto_en'],
            'fondo_cent' => $datos['fondo_cent'], 'estado' => $abierto === null ? EstadoDelTurno::Abierto : EstadoDelTurno::CerradoLocal,
        ]);
        if ($abierto !== null) {
            BandejaDeRevision::anotar(TipoDeRevision::FueraDeTurno, $equipo->local_id, 'turno_caja', $datos['turno_id'], ['turno_id' => $abierto->id]);
        }
        $this->turnos->revisarPermiso($operacion, Capacidad::TurnoAbrir, 'turno_caja', $datos['turno_id']);
        Bitacora::registrar(AccionDeSincronizacion::AbrirTurno, 'turno_caja', $datos['turno_id'], [
            'fondo_cent' => $datos['fondo_cent'], 'ocurrido_en' => $datos['abierto_en'],
        ], $equipo->local_id);

        return ['turno_id' => $datos['turno_id']];
    }
}
