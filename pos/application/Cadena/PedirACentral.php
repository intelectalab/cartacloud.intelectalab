<?php

namespace Pos\Application\Cadena;

use Closure;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Pos\Application\Costeo\Operacion;
use Pos\Domain\Cadena\EstadoDePedido;
use Pos\Domain\Costeo\TipoDeMovimientoDeStock;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Cadena\LineaDePedido;
use Pos\Infrastructure\Cadena\Lote;
use Pos\Infrastructure\Cadena\PedidoCentral;
use Pos\Infrastructure\Cadena\SaldoDeLotes;
use Pos\Infrastructure\Costeo\Insumo;
use Pos\Infrastructure\Costeo\InsumosGuardados;
use Pos\Infrastructure\Costeo\Inventario;
use Pos\Infrastructure\Costeo\Origen;

final readonly class PedirACentral
{
    public function __construct(
        private Operacion $operacion,
        private InsumosGuardados $insumos,
        private Inventario $inventario,
    ) {}

    /** @param  list<array{insumo_id: int, pedido_mil: int}>  $lineas */
    public function pedir(int $localId, int $centralId, array $lineas, ?string $nota): PedidoCentral
    {
        return $this->operacion->enLocal(Capacidad::InventarioMover, $localId, function (int $por) use ($localId, $centralId, $lineas, $nota): PedidoCentral {
            if ($localId === $centralId) {
                throw Problema::de(CodigoDeError::DatosInvalidos, ['central_id' => 'Una cocina central no se pide a sí misma.']);
            }
            ProducirLote::exigirCentral($centralId);
            $this->insumos->activos(array_column($lineas, 'insumo_id'));
            $pedido = PedidoCentral::query()->create(['local_origen_id' => $localId, 'central_id' => $centralId, 'pedido_en' => DB::raw('now()'), 'pedido_por' => $por, 'nota' => $nota]);
            foreach ($lineas as $linea) {
                LineaDePedido::query()->create(['pedido_id' => $pedido->id, 'insumo_id' => $linea['insumo_id'], 'pedido_mil' => $linea['pedido_mil']]);
            }
            Bitacora::registrar(AccionDeCadena::PedirACentral, 'pedido_central', $pedido->id, ['central_id' => $centralId, 'lineas' => $lineas], $localId);

            return $pedido->refresh();
        });
    }

    /** @param  list<array{linea_id: int, despachado_mil: int, lote_id?: int|null}>  $partes */
    public function despachar(int $id, array $partes): void
    {
        $this->operacion->enEmpresa(Capacidad::CocinaCentralGestionar, function (int $por) use ($id, $partes): void {
            $this->avanzar($id, EstadoDePedido::Pedido, function (PedidoCentral $pedido, Collection $lineas) use ($partes, $por): void {
                $partes = array_values(array_filter($partes, fn (array $parte): bool => $parte['despachado_mil'] > 0));
                if ($partes === []) {
                    throw Problema::de(CodigoDeError::DatosInvalidos, ['lineas' => 'Escribe cuánto despachas de al menos un producto.']);
                }
                $insumos = Insumo::query()->findMany($lineas->pluck('insumo_id'))->keyBy('id');
                $lotes = Lote::query()->whereKey(array_filter(array_column($partes, 'lote_id')))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $disponibles = SaldoDeLotes::de(array_values($lotes->all()));
                $almacenId = $this->inventario->almacenDe($pedido->central_id);
                $existencias = $this->inventario->bloquear($almacenId, array_values($lineas->pluck('insumo_id')->all()));
                $usadas = [];
                foreach ($partes as $lugar => $parte) {
                    $linea = $lineas->get($parte['linea_id']) ?? throw Problema::de(CodigoDeError::RelacionInvalida);
                    $loteId = $parte['lote_id'] ?? null;
                    $lote = $loteId === null ? null : $lotes->get($loteId);
                    if ($loteId === null && $insumos->get($linea->insumo_id)?->es_preparacion === true) {
                        throw self::enLinea($lugar, 'lote_id', 'Elige de qué lote sale.');
                    }
                    if ($loteId !== null && ($lote === null || $lote->local_id !== $pedido->central_id || $lote->insumo_id !== $linea->insumo_id)) {
                        throw self::enLinea($lugar, 'lote_id', 'Ese lote no es de este producto.');
                    }
                    if ($lote !== null) {
                        $disponibles[$lote->id] -= $parte['despachado_mil'];
                        if ($disponibles[$lote->id] < 0) {
                            throw self::enLinea($lugar, 'despachado_mil', "Al lote $lote->codigo_lote no le queda tanto.");
                        }
                    }
                    $costo = $existencias[$linea->insumo_id]->costoPromedioMc;
                    $datos = ['despachado_mil' => $parte['despachado_mil'], 'lote_id' => $loteId, 'costo_unit_mc' => $costo];
                    if (isset($usadas[$linea->id])) {
                        LineaDePedido::query()->create(['pedido_id' => $pedido->id, 'insumo_id' => $linea->insumo_id, 'pedido_mil' => 0, ...$datos]);
                    } else {
                        $linea->update($datos);
                        $usadas[$linea->id] = true;
                    }
                    $this->inventario->mover($pedido->central_id, $almacenId, $linea->insumo_id, TipoDeMovimientoDeStock::TrasladoSalida, -$parte['despachado_mil'], $costo, new Origen('pedido_central', $pedido->id));
                }
                LineaDePedido::query()->where('pedido_id', $pedido->id)->whereNull('despachado_mil')->update(['despachado_mil' => 0]);
                PedidoCentral::query()->whereKey($pedido->id)->update(['estado' => EstadoDePedido::Despachado->value, 'despachado_en' => DB::raw('now()'), 'despachado_por' => $por]);
                Bitacora::registrar(AccionDeCadena::DespacharPedido, 'pedido_central', $pedido->id, ['lineas' => $partes], $pedido->central_id);
            });
        });
    }

    /** @param  list<array{linea_id: int, recibido_mil: int}>  $partes */
    public function recibir(int $id, array $partes, ?string $nota): void
    {
        $pedido = PedidoCentral::query()->findOrFail($id);
        $this->operacion->enLocal(Capacidad::InventarioMover, $pedido->local_origen_id, function (int $por) use ($id, $partes, $nota): void {
            $this->avanzar($id, EstadoDePedido::Despachado, function (PedidoCentral $pedido, Collection $lineas) use ($partes, $nota, $por): void {
                $recibido = array_column($partes, 'recibido_mil', 'linea_id');
                $enviadas = $lineas->filter(fn (LineaDePedido $linea): bool => $linea->despachado_mil > 0);
                if ($enviadas->keys()->diff(array_keys($recibido))->isNotEmpty()) {
                    throw Problema::de(CodigoDeError::DatosInvalidos, ['lineas' => 'Escribe cuánto recibiste de cada producto.']);
                }
                if (array_diff(array_keys($recibido), $lineas->keys()->all()) !== []) {
                    throw Problema::de(CodigoDeError::RelacionInvalida);
                }
                $estado = EstadoDePedido::alRecibir(array_values($lineas->map(fn (LineaDePedido $linea): array => [
                    'despachado' => (int) $linea->despachado_mil, 'recibido' => $recibido[$linea->id] ?? 0,
                ])->all()));
                $nota = trim((string) $nota);
                if ($estado === EstadoDePedido::ConDiferencia && $nota === '') {
                    throw Problema::de(CodigoDeError::DatosInvalidos, ['nota' => 'Escribe qué pasó con la diferencia.']);
                }
                $almacenId = $this->inventario->almacenDe($pedido->local_origen_id);
                $this->inventario->bloquear($almacenId, array_values($lineas->pluck('insumo_id')->all()));
                foreach ($lineas as $linea) {
                    $cantidad = $recibido[$linea->id] ?? 0;
                    $linea->update(['recibido_mil' => $cantidad]);
                    if ($cantidad > 0) {
                        $this->inventario->mover($pedido->local_origen_id, $almacenId, $linea->insumo_id, TipoDeMovimientoDeStock::TrasladoEntrada, $cantidad, (int) $linea->costo_unit_mc, new Origen('pedido_central', $pedido->id));
                    }
                }
                PedidoCentral::query()->whereKey($pedido->id)->update([
                    'estado' => $estado->value, 'recibido_en' => DB::raw('now()'), 'recibido_por' => $por, 'diferencia_nota' => $nota === '' ? null : $nota,
                ]);
                Bitacora::registrar(AccionDeCadena::RecibirPedido, 'pedido_central', $pedido->id, ['estado' => $estado->value, 'lineas' => $partes, 'nota' => $nota], $pedido->local_origen_id);
            });
        });
    }

    public function anular(int $id, string $motivo): void
    {
        $pedido = PedidoCentral::query()->findOrFail($id);
        $this->operacion->enLocal(Capacidad::InventarioMover, $pedido->local_origen_id, function (int $por) use ($id, $motivo): void {
            $this->avanzar($id, EstadoDePedido::Pedido, function (PedidoCentral $pedido) use ($motivo, $por): void {
                PedidoCentral::query()->whereKey($pedido->id)->update(['anulado_en' => DB::raw('now()'), 'anulado_por' => $por, 'anulado_motivo' => $motivo]);
                Bitacora::registrar(AccionDeCadena::AnularPedido, 'pedido_central', $pedido->id, ['motivo' => $motivo], $pedido->local_origen_id);
            });
        });
    }

    /** @param  Closure(PedidoCentral, Collection<int, LineaDePedido>): void  $accion */
    private function avanzar(int $id, EstadoDePedido $desde, Closure $accion): void
    {
        $pedido = PedidoCentral::query()->lockForUpdate()->findOrFail($id);
        if ($pedido->estado !== $desde || $pedido->anulado_en !== null) {
            throw ErrorDeCadena::PedidoAvanzado->problema();
        }
        $accion($pedido, LineaDePedido::query()->where('pedido_id', $id)->orderBy('insumo_id')->orderBy('id')->get()->keyBy('id'));
    }

    private static function enLinea(int $lugar, string $campo, string $texto): Problema
    {
        return Problema::de(CodigoDeError::DatosInvalidos, ["lineas.$lugar.$campo" => $texto]);
    }
}
