<?php

namespace Pos\Application\Costeo;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Costeo\AlertaDePrecio;
use Pos\Domain\Costeo\CompraDeInsumo;
use Pos\Domain\Costeo\Costo;
use Pos\Domain\Costeo\TipoDeMovimientoDeStock;
use Pos\Domain\Costeo\UnidadDeCompra;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Costeo\AlertaDeLaEmpresa;
use Pos\Infrastructure\Costeo\ComprasGuardadas;
use Pos\Infrastructure\Costeo\InsumosGuardados;
use Pos\Infrastructure\Costeo\Inventario;
use Pos\Infrastructure\Costeo\LineaDeRecepcion;
use Pos\Infrastructure\Costeo\OrdenesGuardadas;
use Pos\Infrastructure\Costeo\Origen;
use Pos\Infrastructure\Costeo\Proveedor;
use Pos\Infrastructure\Costeo\Recepcion;

final readonly class RegistrarCompra
{
    public function __construct(
        private Operacion $operacion,
        private InsumosGuardados $insumos,
        private Inventario $inventario,
        private ComprasGuardadas $compras,
        private AlertaDeLaEmpresa $alerta,
        private OrdenesGuardadas $ordenes,
        private PagarAProveedores $pagos,
    ) {}

    public function recibir(CompraRecibida $compra): ResultadoDeCompra
    {
        return $this->operacion->enLocal(Capacidad::CompraRegistrar, $compra->localId, function (int $por) use ($compra): ResultadoDeCompra {
            if ($compra->lineas === []) {
                throw Problema::de(CodigoDeError::DatosInvalidos, ['lineas' => 'Agrega al menos un insumo.']);
            }
            if (! Proveedor::query()->whereKey($compra->proveedorId)->where('activo', true)->exists()) {
                throw Problema::de(CodigoDeError::RelacionInvalida);
            }

            if ($compra->ordenId !== null) {
                $this->revisarOrden($compra, $compra->ordenId);
            }

            $ids = array_map(fn (LineaComprada $linea): int => $linea->insumoId, $compra->lineas);
            $insumos = $this->insumos->activos($ids);
            $almacenId = $this->inventario->almacenDe($compra->localId);
            $this->inventario->bloquear($almacenId, $ids);
            $recepcion = Recepcion::query()->create([
                'almacen_id' => $almacenId, 'proveedor_id' => $compra->proveedorId, 'tipo_comprobante' => $compra->comprobante->value,
                'doc_proveedor' => $compra->documento, 'total_cent' => self::totalCent($compra), 'recibido_por' => $por,
                'orden_compra_id' => $compra->ordenId,
            ]);

            $umbralBp = $this->alerta->umbralBp();
            $alertas = [];
            foreach ($compra->lineas as $linea) {
                $alertas[] = $this->recibirLinea($compra, $linea, new UnidadDeCompra($insumos[$linea->insumoId]->factor_conversion), $recepcion, $umbralBp);
            }
            if ($compra->ordenId !== null) {
                $this->ordenes->actualizarEstado($compra->ordenId);
            }
            Bitacora::registrar(AccionDeCosteo::RecibirCompra, 'recepcion', $recepcion->id, [
                'total_cent' => $recepcion->total_cent, 'orden_compra_id' => $compra->ordenId,
            ], $compra->localId);
            $cuenta = $this->pagos->abrirCuenta($compra->localId, $recepcion);
            if ($cuenta !== null && $compra->pago !== null) {
                $this->pagos->registrar($cuenta, $cuenta->saldo_cent, $compra->pago, $por);
            }

            return new ResultadoDeCompra($recepcion->id, array_values(array_filter($alertas)));
        });
    }

    private function revisarOrden(CompraRecibida $compra, int $ordenId): void
    {
        $orden = $this->ordenes->bloquear($ordenId);
        if ($orden->local_id !== $compra->localId || $orden->proveedor_id !== $compra->proveedorId) {
            throw ErrorDeCosteo::OrdenDeOtroProveedor->problema();
        }
        if (! $orden->estado->recibe()) {
            throw ErrorDeCosteo::OrdenTerminada->problema();
        }
    }

    private function recibirLinea(CompraRecibida $compra, LineaComprada $linea, UnidadDeCompra $unidad, Recepcion $recepcion, int $umbralBp): ?AlertaDeInsumo
    {
        $registrada = CompraDeInsumo::registrar($compra->comprobante, $linea->precioUnitCent, $linea->igvUnitCent, $linea->daCreditoFiscal);
        $cantidad = $unidad->cantidadDeConsumoMil($linea->cantidadCompraMil);
        $costo = $unidad->costoDeConsumoMc($registrada->costoCent);
        $anterior = $this->compras->costoAnteriorCent($recepcion->almacen_id, $linea->insumoId, $recepcion->id);
        $variacion = AlertaDePrecio::comparar($anterior, $registrada->costoCent, $umbralBp);

        LineaDeRecepcion::query()->create([
            'recepcion_id' => $recepcion->id, 'insumo_id' => $linea->insumoId, 'cantidad_compra_mil' => $linea->cantidadCompraMil,
            'precio_unit_compra_cent' => $registrada->precioCent, 'igv_unit_compra_cent' => $registrada->igvCent,
            'da_credito_fiscal' => $registrada->daCreditoFiscal, 'costo_unit_compra_cent' => $registrada->costoCent,
            'variacion_precio_bp' => $variacion->variacionBp,
        ]);
        $this->inventario->mover(
            $compra->localId,
            $recepcion->almacen_id,
            $linea->insumoId,
            TipoDeMovimientoDeStock::Compra,
            $cantidad,
            $costo,
            new Origen('recepcion', $recepcion->id),
        );

        return $variacion->superaUmbral
            ? new AlertaDeInsumo($linea->insumoId, (int) $variacion->variacionBp, $unidad->costoDeConsumoMc((int) $anterior), $costo)
            : null;
    }

    private static function totalCent(CompraRecibida $compra): int
    {
        return EnteroExacto::sumar(...array_map(
            fn (LineaComprada $linea): int => Costo::deCantidad($linea->cantidadCompraMil, $linea->precioUnitCent),
            $compra->lineas,
        ));
    }
}
