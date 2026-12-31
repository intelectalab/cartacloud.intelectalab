<?php

namespace Pos\Application\Costeo;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Application\Permisos\Autoridad;
use Pos\Domain\Caja\EstadoDelTurno;
use Pos\Domain\Caja\MovimientoDeCaja;
use Pos\Domain\Caja\TipoDeMovimiento;
use Pos\Domain\Costeo\FormaDePagoAProveedor;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Caja\MovimientoGuardado;
use Pos\Infrastructure\Caja\TurnoDeCaja;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Costeo\CuentaPorPagar;
use Pos\Infrastructure\Costeo\PagoAProveedor;
use Pos\Infrastructure\Costeo\Proveedor;
use Pos\Infrastructure\Costeo\Recepcion;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;

final readonly class PagarAProveedores
{
    public function __construct(private Operacion $operacion, private AsignacionesGuardadas $asignaciones) {}

    public function abrirCuenta(int $localId, Recepcion $compra): ?CuentaPorPagar
    {
        if ($compra->total_cent === 0) {
            return null;
        }
        $dias = (int) Proveedor::query()->findOrFail($compra->proveedor_id)->getAttribute('dias_credito');

        return CuentaPorPagar::query()->create([
            'local_id' => $localId, 'proveedor_id' => $compra->proveedor_id, 'recepcion_id' => $compra->id,
            'monto_cent' => $compra->total_cent, 'saldo_cent' => $compra->total_cent,
            'vence_en' => date('Y-m-d', (int) strtotime(Calendario::diaOperativo($localId)." +$dias days")),
        ]);
    }

    public function pagar(int $cuentaId, int $montoCent, PagoNuevo $pago): int
    {
        $localId = CuentaPorPagar::query()->findOrFail($cuentaId)->local_id;

        return $this->operacion->enLocal(Capacidad::CompraRegistrar, $localId, function (int $por) use ($cuentaId, $montoCent, $pago): int {
            $cuenta = $this->bloquear($cuentaId);
            if ($cuenta->saldo_cent === 0) {
                throw ErrorDeCosteo::CuentaPagada->problema();
            }
            if ($montoCent < 1 || $montoCent > $cuenta->saldo_cent) {
                throw Problema::de(CodigoDeError::DatosInvalidos, ['monto_cent' => 'Escribe un monto que no pase de lo que falta pagar.']);
            }

            return $this->registrar($cuenta, $montoCent, $pago, $por);
        });
    }

    public function registrar(CuentaPorPagar $cuenta, int $montoCent, PagoNuevo $pago, int $por): int
    {
        $movimientoId = $pago->turnoId === null ? null : $this->sacarDeCaja($cuenta, $montoCent, $pago, $por);
        $guardado = PagoAProveedor::query()->create([
            'cuenta_por_pagar_id' => $cuenta->id, 'monto_cent' => $montoCent, 'forma' => $pago->forma->value,
            'caja_movimiento_id' => $movimientoId, 'registrado_por' => $por, 'referencia' => $pago->referencia,
        ]);
        $cuenta->update(['saldo_cent' => $cuenta->saldo_cent - $montoCent]);
        Bitacora::registrar(AccionDeCosteo::PagarAProveedor, 'pago_proveedor', $guardado->id, [
            'cuenta_por_pagar_id' => $cuenta->id, 'proveedor_id' => $cuenta->proveedor_id, 'monto_cent' => $montoCent,
            'forma' => $pago->forma->value, 'caja_movimiento_id' => $movimientoId,
        ], $cuenta->local_id);

        return $guardado->id;
    }

    public function anular(int $pagoId, string $motivo): void
    {
        $pedido = PagoAProveedor::query()->findOrFail($pagoId);
        $this->operacion->enLocal(Capacidad::CompraRegistrar, $pedido->localId(), function (int $por) use ($pedido, $motivo): void {
            $motivo = Autoridad::motivo($motivo);
            $cuenta = $this->bloquear($pedido->cuenta_por_pagar_id);
            $pago = PagoAProveedor::query()->lockForUpdate()->findOrFail($pedido->id);
            if ($pago->anulado_en !== null) {
                throw ErrorDeCosteo::PagoAnulado->problema();
            }
            $devolucionId = $pago->caja_movimiento_id === null ? null : $this->devolverACaja($cuenta, $pago, $por);
            $pago->update([
                'anulado_en' => DB::raw('now()'), 'anulado_por' => $por, 'anulado_motivo' => $motivo, 'devolucion_movimiento_id' => $devolucionId,
            ]);
            $cuenta->update(['saldo_cent' => $cuenta->saldo_cent + $pago->monto_cent]);
            Bitacora::registrar(AccionDeCosteo::AnularPagoAProveedor, 'pago_proveedor', $pago->id, [
                'cuenta_por_pagar_id' => $cuenta->id, 'monto_cent' => $pago->monto_cent, 'motivo' => $motivo, 'caja_movimiento_id' => $devolucionId,
            ], $cuenta->local_id);
        });
    }

    private function sacarDeCaja(CuentaPorPagar $cuenta, int $montoCent, PagoNuevo $pago, int $por): string
    {
        if ($pago->forma !== FormaDePagoAProveedor::Efectivo) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['forma' => 'De la caja solo sale efectivo.']);
        }

        return $this->moverCaja($cuenta, (string) $pago->turnoId, TipoDeMovimiento::Egreso, $montoCent, 'Pago a '.$this->nombreDe($cuenta), $por);
    }

    private function devolverACaja(CuentaPorPagar $cuenta, PagoAProveedor $pago, int $por): string
    {
        $turnoId = MovimientoGuardado::query()->whereKey($pago->caja_movimiento_id)->valueOrFail('turno_id');

        return $this->moverCaja($cuenta, (string) $turnoId, TipoDeMovimiento::Ingreso, $pago->monto_cent, 'Se anuló el pago a '.$this->nombreDe($cuenta), $por);
    }

    private function moverCaja(CuentaPorPagar $cuenta, string $turnoId, TipoDeMovimiento $tipo, int $montoCent, string $causa, int $por): string
    {
        Autoridad::actual($this->asignaciones)->exigir(Capacidad::CajaMovimiento, $cuenta->local_id);
        $turno = TurnoDeCaja::query()->whereKey($turnoId)->where('local_id', $cuenta->local_id)->lockForUpdate()->first()
            ?? throw Problema::de(CodigoDeError::RelacionInvalida);
        if ($turno->estado !== EstadoDelTurno::Abierto) {
            throw ErrorDeCosteo::CajaCerrada->problema();
        }
        $movimiento = new MovimientoDeCaja($tipo, $montoCent, $causa);
        $id = (string) Str::uuid();
        MovimientoGuardado::query()->create([
            'id' => $id, 'turno_id' => $turno->id, 'tipo' => $movimiento->tipo->value, 'monto_cent' => $movimiento->montoCent,
            'causa' => $movimiento->causa, 'usuario_id' => $por, 'ocurrido_en' => DB::raw('now()'),
        ]);

        return $id;
    }

    private function bloquear(int $cuentaId): CuentaPorPagar
    {
        return CuentaPorPagar::query()->lockForUpdate()->findOrFail($cuentaId);
    }

    private function nombreDe(CuentaPorPagar $cuenta): string
    {
        return Str::limit(Proveedor::query()->findOrFail($cuenta->proveedor_id)->razon_social, 150);
    }
}
