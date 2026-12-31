<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Costeo\Ingrediente;
use Pos\Domain\Costeo\RecetaVigente;

final class RecetasGuardadas
{
    /** @return array<int, RecetaVigente> */
    public function dePlatos(): array
    {
        return $this->vigentes('producto_id');
    }

    /**
     * @param  list<int>  $productoIds
     * @return array<int, RecetaVigente>
     */
    public function dePlatosEn(array $productoIds, string $instante): array
    {
        return $this->vigentes('producto_id', $productoIds, $instante);
    }

    /** @return array<int, RecetaVigente> */
    public function dePreparaciones(): array
    {
        return $this->vigentes('insumo_id');
    }

    public function usanElInsumo(int $insumoId): bool
    {
        return array_any(
            [...$this->dePlatos(), ...$this->dePreparaciones()],
            fn (RecetaVigente $receta): bool => $receta->usa($insumoId),
        );
    }

    public function guardarDePlato(int $productoId, RecetaVigente $receta, ?string $procedimiento, int $por): int
    {
        return $this->guardar('producto_id', $productoId, $receta, $procedimiento, $por);
    }

    public function guardarDePreparacion(int $insumoId, RecetaVigente $receta, ?string $procedimiento, int $por): int
    {
        return $this->guardar('insumo_id', $insumoId, $receta, $procedimiento, $por);
    }

    public function deProducto(int $productoId): ?Receta
    {
        return Receta::query()->where('producto_id', $productoId)->first();
    }

    public function deInsumo(int $insumoId): ?Receta
    {
        return Receta::query()->where('insumo_id', $insumoId)->first();
    }

    public function versionVigente(Receta $receta): ?VersionDeReceta
    {
        return VersionDeReceta::query()->where('receta_id', $receta->id)->where('vigente_desde', '<=', DB::raw('now()'))
            ->orderByDesc('vigente_desde')->orderByDesc('numero')->first();
    }

    public function version(Receta $receta, int $numero): VersionDeReceta
    {
        return VersionDeReceta::query()->where('receta_id', $receta->id)->where('numero', $numero)->firstOrFail();
    }

    public function contenidoDe(VersionDeReceta $version): RecetaVigente
    {
        return self::contenido($version, LineaDeVersion::query()->where('receta_version_id', $version->id)->orderBy('id')->get());
    }

    private function guardar(string $columna, int $id, RecetaVigente $contenido, ?string $procedimiento, int $por): int
    {
        Receta::query()->insertOrIgnore(['tenant_id' => Tenancy::actual(), $columna => $id]);
        $receta = Receta::query()->where($columna, $id)->lockForUpdate()->firstOrFail();
        $version = VersionDeReceta::query()->create([
            'receta_id' => $receta->id,
            'numero' => (int) VersionDeReceta::query()->where('receta_id', $receta->id)->max('numero') + 1,
            'vigente_desde' => DB::raw('now()'),
            'rendimiento_mil' => $contenido->rendimientoMil,
            'procedimiento' => $procedimiento,
            'creado_por' => $por,
        ]);
        LineaDeVersion::query()->insert(array_map(fn (Ingrediente $ingrediente): array => [
            'tenant_id' => Tenancy::actual(), 'receta_version_id' => $version->id, 'insumo_id' => $ingrediente->insumoId,
            'cantidad_neta_mil' => $ingrediente->cantidadNetaMil, 'rendimiento_bp' => $ingrediente->rendimientoBp,
        ], $contenido->ingredientes));

        return $version->id;
    }

    /**
     * @param  list<int>|null  $ids
     * @return array<int, RecetaVigente>
     */
    private function vigentes(string $columna, ?array $ids = null, ?string $instante = null): array
    {
        $recetas = Receta::query()->whereNotNull($columna)
            ->when($ids !== null, fn ($consulta) => $consulta->whereIn($columna, $ids ?? []))->pluck($columna, 'id');
        $versiones = VersionDeReceta::query()->whereIn('receta_id', $recetas->keys())->where('vigente_desde', '<=', $instante ?? DB::raw('now()'))
            ->orderBy('receta_id')->orderByDesc('vigente_desde')->orderByDesc('numero')
            ->selectRaw('distinct on (receta_id) *')->get();
        $lineas = LineaDeVersion::query()->whereIn('receta_version_id', $versiones->pluck('id'))->orderBy('id')->get()->groupBy('receta_version_id');

        $vigentes = [];
        foreach ($versiones as $version) {
            $vigentes[(int) $recetas[$version->receta_id]] = self::contenido($version, $lineas[$version->id] ?? new Collection);
        }

        return $vigentes;
    }

    /** @param  Collection<int, LineaDeVersion>  $lineas */
    private static function contenido(VersionDeReceta $version, Collection $lineas): RecetaVigente
    {
        return new RecetaVigente(
            $version->id,
            array_values($lineas->map(
                fn (LineaDeVersion $linea): Ingrediente => new Ingrediente($linea->insumo_id, $linea->cantidad_neta_mil, $linea->rendimiento_bp),
            )->all()),
            $version->rendimiento_mil,
        );
    }
}
