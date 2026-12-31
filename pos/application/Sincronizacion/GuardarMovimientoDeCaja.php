<?php

namespace Pos\Application\Sincronizacion;

use Core\Audit\Bitacora;
use Illuminate\Validation\Rule;
use Pos\Domain\Caja\MovimientoDeCaja;
use Pos\Domain\Caja\TipoDeMovimiento;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Caja\MovimientoGuardado;

final readonly class GuardarMovimientoDeCaja implements Manejador
{
    public function __construct(private TurnosDelEquipo $turnos) {}

    public function guardar(OperacionDelEquipo $operacion): array
    {
        $datos = $operacion->validate([
            'movimiento_id' => ['required', 'uuid'],
            'turno_id' => ['required', 'uuid'],
            'tipo' => ['required', Rule::enum(TipoDeMovimiento::class)],
            'monto_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'causa' => ['required', 'string', 'max:200'],
            'ocurrido_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'autorizacion_id' => ['nullable', 'uuid'],
        ]);
        $movimiento = new MovimientoDeCaja(TipoDeMovimiento::from($datos['tipo']), $datos['monto_cent'], $datos['causa']);
        $turno = $this->turnos->bloquear($operacion, $datos['turno_id']);
        MovimientoGuardado::query()->create([
            'id' => $datos['movimiento_id'], 'turno_id' => $turno->id, 'tipo' => $movimiento->tipo->value, 'monto_cent' => $movimiento->montoCent,
            'causa' => $movimiento->causa, 'usuario_id' => $operacion->personaId(), 'autorizacion_id' => $datos['autorizacion_id'] ?? null, 'ocurrido_en' => $datos['ocurrido_en'],
        ]);
        $this->turnos->revisarQueSigaAbierto($operacion, $turno, 'caja_movimiento', $datos['movimiento_id']);
        $this->turnos->revisarPermiso(
            $operacion, $movimiento->tipo === TipoDeMovimiento::AperturaCajon ? Capacidad::CajonAbrirSinVenta : Capacidad::CajaMovimiento,
            'caja_movimiento', $datos['movimiento_id'], $datos['autorizacion_id'] ?? null,
        );
        Bitacora::registrar(AccionDeSincronizacion::MoverCaja, 'caja_movimiento', $datos['movimiento_id'], [
            'tipo' => $datos['tipo'], 'monto_cent' => $datos['monto_cent'], 'causa' => $datos['causa'],
        ], $operacion->dispositivo->local_id);

        return ['movimiento_id' => $datos['movimiento_id']];
    }
}
