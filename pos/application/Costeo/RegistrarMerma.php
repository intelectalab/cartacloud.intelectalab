<?php

namespace Pos\Application\Costeo;

use Core\Audit\Bitacora;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Domain\Costeo\CausaDeMerma;
use Pos\Domain\Costeo\CosteoDeMerma;
use Pos\Domain\Costeo\TipoDeMovimientoDeStock;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Costeo\InsumosGuardados;
use Pos\Infrastructure\Costeo\Inventario;
use Pos\Infrastructure\Costeo\MermaRegistrada;
use Pos\Infrastructure\Costeo\Origen;

final readonly class RegistrarMerma
{
    public function __construct(
        private Operacion $operacion,
        private InsumosGuardados $insumos,
        private Inventario $inventario,
    ) {}

    public function deAlmacen(int $localId, int $insumoId, int $cantidadMil, CausaDeMerma $causa, ?string $detalle = null): string
    {
        return $this->operacion->enLocal(Capacidad::InventarioMover, $localId, function (int $por) use ($localId, $insumoId, $cantidadMil, $causa, $detalle): string {
            $this->insumos->activos([$insumoId]);
            $almacenId = $this->inventario->almacenDe($localId);
            $costoUnitMc = $this->inventario->bloquear($almacenId, [$insumoId])[$insumoId]->costoPromedioMc;
            $costo = CosteoDeMerma::deAlmacen($cantidadMil, $costoUnitMc, $causa, $detalle);
            $merma = MermaRegistrada::query()->create([
                'id' => (string) Str::uuid(), 'local_id' => $localId, 'clase' => 'almacen', 'insumo_id' => $insumoId,
                'cantidad_mil' => $cantidadMil, 'costo_cent' => $costo, 'causa' => $causa->value,
                'causa_texto' => $detalle === null ? null : trim($detalle), 'registrado_por' => $por, 'ocurrido_en' => DB::raw('now()'),
            ]);
            $this->inventario->mover($localId, $almacenId, $insumoId, TipoDeMovimientoDeStock::Merma, -$cantidadMil, $costoUnitMc, new Origen('merma', $merma->id));
            Bitacora::registrar(AccionDeCosteo::RegistrarMerma, 'merma', $merma->id, [
                'insumo_id' => $insumoId, 'cantidad_mil' => $cantidadMil, 'causa' => $causa->value,
            ], $localId);

            return $merma->id;
        });
    }
}
