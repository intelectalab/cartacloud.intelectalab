<?php

namespace Pos\Application\Costeo;

use Closure;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Illuminate\Support\Facades\DB;
use Pos\Application\Permisos\Autoridad;
use Pos\Domain\Costeo\EstadoDeOrden;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Costeo\InsumosGuardados;
use Pos\Infrastructure\Costeo\LineaDeOrden;
use Pos\Infrastructure\Costeo\OrdenDeCompra;
use Pos\Infrastructure\Costeo\OrdenesGuardadas;
use Pos\Infrastructure\Costeo\Proveedor;

final readonly class AdministrarOrdenes
{
    public function __construct(
        private Operacion $operacion,
        private OrdenesGuardadas $ordenes,
        private InsumosGuardados $insumos,
    ) {}

    public function emitir(int $localId, OrdenPedida $pedida): int
    {
        return $this->operacion->enLocal(Capacidad::CompraRegistrar, $localId, function (int $por) use ($localId, $pedida): int {
            $this->revisar($pedida);
            $orden = OrdenDeCompra::query()->create([
                'local_id' => $localId, 'proveedor_id' => $pedida->proveedorId, 'numero' => $this->ordenes->siguienteNumero(),
                'estado' => EstadoDeOrden::Emitida, 'creado_por' => $por, 'entrega_en' => $pedida->entregaEn, 'nota' => $pedida->nota,
            ]);
            $this->guardarLineas($orden->id, $pedida);
            Bitacora::registrar(AccionDeCosteo::EmitirOrden, 'orden_compra', $orden->id, [
                'numero' => $orden->numero, 'proveedor_id' => $pedida->proveedorId,
            ], $localId);

            return $orden->id;
        });
    }

    public function editar(int $id, OrdenPedida $pedida): void
    {
        $this->conOrden($id, function (OrdenDeCompra $orden) use ($pedida): void {
            if ($orden->estado !== EstadoDeOrden::Emitida) {
                throw ErrorDeCosteo::OrdenConRecepciones->problema();
            }
            $this->revisar($pedida);
            $antes = [
                ...$orden->only(['proveedor_id', 'entrega_en', 'nota']),
                'lineas' => $this->ordenes->lineas($orden->id)->map(fn (LineaDeOrden $linea): array => $linea->only(['insumo_id', 'cantidad_compra_mil', 'precio_unit_cent']))->all(),
            ];
            $orden->update(['proveedor_id' => $pedida->proveedorId, 'entrega_en' => $pedida->entregaEn, 'nota' => $pedida->nota]);
            LineaDeOrden::query()->where('orden_compra_id', $orden->id)->whereNull('retirada_en')->update(['retirada_en' => DB::raw('now()')]);
            $this->guardarLineas($orden->id, $pedida);
            Bitacora::registrar(AccionDeCosteo::EditarOrden, 'orden_compra', $orden->id, ['numero' => $orden->numero, 'antes' => $antes], $orden->local_id);
        });
    }

    public function cancelar(int $id, string $motivo): void
    {
        $this->conOrden($id, function (OrdenDeCompra $orden, int $por) use ($motivo): void {
            $motivo = Autoridad::motivo($motivo);
            if (! $orden->estado->recibe()) {
                throw ErrorDeCosteo::OrdenTerminada->problema();
            }
            $orden->update([
                'estado' => EstadoDeOrden::Cancelada, 'cancelado_por' => $por, 'cancelado_en' => DB::raw('now()'), 'cancelado_motivo' => $motivo,
            ]);
            Bitacora::registrar(AccionDeCosteo::CancelarOrden, 'orden_compra', $orden->id, ['numero' => $orden->numero, 'motivo' => $motivo], $orden->local_id);
        });
    }

    /** @param  Closure(OrdenDeCompra, int): void  $accion */
    private function conOrden(int $id, Closure $accion): void
    {
        $localId = OrdenDeCompra::query()->findOrFail($id)->local_id;
        $this->operacion->enLocal(Capacidad::CompraRegistrar, $localId, function (int $por) use ($id, $accion): void {
            $accion($this->ordenes->bloquear($id), $por);
        });
    }

    private function revisar(OrdenPedida $pedida): void
    {
        if (! Proveedor::query()->whereKey($pedida->proveedorId)->where('activo', true)->exists()) {
            throw Problema::de(CodigoDeError::RelacionInvalida);
        }
        $this->insumos->activos(array_map(fn (LineaPedida $linea): int => $linea->insumoId, $pedida->lineas));
    }

    private function guardarLineas(int $ordenId, OrdenPedida $pedida): void
    {
        foreach ($pedida->lineas as $linea) {
            LineaDeOrden::query()->create([
                'orden_compra_id' => $ordenId, 'insumo_id' => $linea->insumoId,
                'cantidad_compra_mil' => $linea->cantidadCompraMil, 'precio_unit_cent' => $linea->precioUnitCent,
            ]);
        }
    }
}
