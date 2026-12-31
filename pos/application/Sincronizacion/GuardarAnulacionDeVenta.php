<?php

namespace Pos\Application\Sincronizacion;

use Core\Audit\Bitacora;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Application\Comercial\LoComercialDeLaVenta;
use Pos\Domain\Caja\FormaDePago;
use Pos\Domain\Caja\TipoDeMovimiento;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Sincronizacion\MotivoDeRechazo;
use Pos\Infrastructure\Caja\MovimientoGuardado;
use Pos\Infrastructure\Sincronizacion\VentaRecibida;

final readonly class GuardarAnulacionDeVenta implements Manejador
{
    public function __construct(private TurnosDelEquipo $turnos, private LoComercialDeLaVenta $comercial, private PagosConTarjeta $tarjetas) {}

    public function guardar(OperacionDelEquipo $operacion): array
    {
        $datos = $operacion->validate([
            'venta_id' => ['required', 'uuid'],
            'turno_id' => ['required', 'uuid'],
            'motivo' => ['required', 'string', 'max:200'],
            'anulado_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'autorizacion_id' => ['nullable', 'uuid'],
            'devolucion_id' => ['nullable', 'uuid'],
        ]);
        $localId = $operacion->dispositivo->local_id;
        $turno = $this->turnos->bloquear($operacion, $datos['turno_id']);
        $venta = VentaRecibida::query()->whereKey($datos['venta_id'])->where('local_id', $localId)->lockForUpdate()->first()
            ?? throw new OperacionRechazada(MotivoDeRechazo::VentaNoEncontrada);
        if ($venta->estado === 'anulada') {
            throw new OperacionRechazada(MotivoDeRechazo::VentaYaAnulada);
        }
        VentaRecibida::query()->whereKey($venta->id)->where('dia_operativo', $venta->dia_operativo)->update([
            'estado' => 'anulada', 'anulado_en' => $datos['anulado_en'], 'anulado_por' => $operacion->personaId(),
            'anulado_motivo' => $datos['motivo'], 'anulado_turno_id' => $turno->id,
        ]);
        $this->comercial->anular($venta->id);
        $this->tarjetas->devolver($venta->id);
        if ($venta->turno_id !== $turno->id) {
            $this->devolverEfectivo($operacion, $venta, $datos);
        }
        $this->turnos->revisarQueSigaAbierto($operacion, $turno, 'venta', $venta->id);
        $this->turnos->revisarPermiso($operacion, Capacidad::ComprobanteAnular, 'venta', $venta->id, $datos['autorizacion_id'] ?? null);
        Bitacora::registrar(AccionDeSincronizacion::AnularVenta, 'venta', $venta->id, [
            'motivo' => $datos['motivo'], 'total_cent' => $venta->total_cent, 'autorizacion_id' => $datos['autorizacion_id'] ?? null,
        ], $localId);

        return ['venta_id' => $venta->id];
    }

    /** @param  array<string, mixed>  $datos */
    private function devolverEfectivo(OperacionDelEquipo $operacion, VentaRecibida $venta, array $datos): void
    {
        $efectivoCent = (int) DB::table('venta_pago')->where('tenant_id', Tenancy::actual())->where('venta_id', $venta->id)
            ->where('forma', FormaDePago::Efectivo->value)->sum('monto_cent');
        if ($efectivoCent === 0) {
            return;
        }
        MovimientoGuardado::query()->create([
            'id' => $datos['devolucion_id'] ?? throw OperacionRechazada::porDatos(['devolucion_id' => 'Falta el identificador de la devolución del efectivo.']),
            'turno_id' => $datos['turno_id'], 'tipo' => TipoDeMovimiento::Egreso->value, 'monto_cent' => $efectivoCent, 'causa' => $datos['motivo'],
            'usuario_id' => $operacion->personaId(), 'autorizacion_id' => $datos['autorizacion_id'] ?? null, 'ocurrido_en' => $datos['anulado_en'],
            'venta_id' => $venta->id,
        ]);
    }
}
