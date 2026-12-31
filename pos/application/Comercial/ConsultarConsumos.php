<?php

namespace Pos\Application\Comercial;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Comercial\ConsumoDePorcion;
use Pos\Domain\Costeo\RecetaVigente;
use Pos\Infrastructure\Costeo\CartaConCostos;
use Pos\Infrastructure\Costeo\RecetasGuardadas;

final readonly class ConsultarConsumos
{
    public function __construct(private RecetasGuardadas $recetas, private CartaConCostos $costos) {}

    /** @param  array<string, array<string, mixed>>  $lineas */
    public function de(int $localId, array $lineas, string $instante): ConsumosDeLaVenta
    {
        $productos = [];
        $modificadores = [];
        foreach ($lineas as $linea) {
            $productos = [...$productos, $linea['producto_id'] ?? null, ...array_column($linea['componentes'] ?? [], 'producto_id')];
            $modificadores = [...$modificadores, ...array_column($linea['modificadores'] ?? [], 'modificador_id')];
        }
        $recetas = $this->recetas->dePlatosEn(self::unicos($productos), $instante);
        $efectos = EfectosDeModificadores::de(self::unicos($modificadores));
        $libro = $this->costos->libroDe($localId);

        $porciones = [];
        foreach ($lineas as $id => $linea) {
            $propia = ['id' => null, 'producto_id' => $linea['producto_id'] ?? null, 'cantidad_mil' => RecetaVigente::UNA_PORCION_MIL];
            foreach ([$propia, ...($linea['componentes'] ?? [])] as $parte) {
                $receta = $recetas[$parte['producto_id'] ?? 0] ?? null;
                $suyos = array_filter($linea['modificadores'] ?? [], fn (array $modificador): bool => ($modificador['linea_componente_id'] ?? null) === $parte['id']);
                $porciones[$id][] = [
                    'componente' => $parte['id'],
                    'version' => $receta?->versionId,
                    'unidades' => $parte['cantidad_mil'],
                    'receta' => ConsumoDePorcion::calcular($receta, array_values(array_map(
                        fn (array $modificador): array => $efectos[$modificador['modificador_id'] ?? 0] ?? [], $suyos,
                    )), $libro),
                ];
            }
        }

        return new ConsumosDeLaVenta($porciones);
    }

    public function deLineaGuardada(int $localId, string $lineaId, string $instante): ConsumosDeLaVenta
    {
        $tabla = fn (string $nombre) => DB::table($nombre)->where('tenant_id', Tenancy::actual());

        return $this->de($localId, [$lineaId => [
            'producto_id' => $tabla('venta_detalle')->where('id', $lineaId)->value('producto_id'),
            'componentes' => $tabla('venta_detalle_componente')->where('venta_detalle_id', $lineaId)->orderBy('id')
                ->get(['id', 'producto_id', 'cantidad_mil'])->map(fn (object $fila): array => (array) $fila)->all(),
            'modificadores' => $tabla('venta_detalle_modificador')->where('venta_detalle_id', $lineaId)->orderBy('id')
                ->get(['modificador_id', 'linea_componente_id'])->map(fn (object $fila): array => (array) $fila)->all(),
        ]], $instante);
    }

    /**
     * @param  list<mixed>  $ids
     * @return list<int>
     */
    private static function unicos(array $ids): array
    {
        return array_values(array_unique(array_filter($ids, is_int(...))));
    }
}
