<?php

namespace Pos\Application\Comercial;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Application\Carta\AdministrarCarta;
use Pos\Application\Carta\Maestros;
use Pos\Infrastructure\Carta\Modificador;
use Pos\Infrastructure\Comercial\EfectoDeModificador;
use Pos\Infrastructure\Costeo\Insumo;

final class EfectosDeModificadores
{
    /** @param  list<array{insumo_id: int, delta_mil: int}>  $efectos */
    public static function guardar(int $modificadorId, array $efectos): void
    {
        DB::transaction(function () use ($modificadorId, $efectos): void {
            $modificador = Modificador::query()->lockForUpdate()->findOrFail($modificadorId);
            foreach ($efectos as $efecto) {
                AdministrarCarta::activo(Insumo::class, $efecto['insumo_id'], 'activo');
            }
            EfectoDeModificador::query()->where('modificador_id', $modificadorId)->whereNotIn('insumo_id', array_column($efectos, 'insumo_id'))
                ->whereNull('retirado_en')->update(['retirado_en' => DB::raw('now()')]);
            EfectoDeModificador::query()->upsert(array_map(fn (array $efecto): array => [
                'tenant_id' => Tenancy::actual(), 'modificador_id' => $modificadorId, 'insumo_id' => $efecto['insumo_id'], 'delta_mil' => $efecto['delta_mil'], 'retirado_en' => null,
            ], $efectos), ['tenant_id', 'modificador_id', 'insumo_id'], ['delta_mil', 'retirado_en']);
            Maestros::anotar(AccionComercial::CambiarEfecto, $modificador, ['insumos' => $efectos]);
        });
    }

    /**
     * @param  list<int>  $modificadorIds
     * @return array<int, array<int, int>>
     */
    public static function de(array $modificadorIds): array
    {
        $efectos = [];
        foreach (EfectoDeModificador::query()->whereIn('modificador_id', $modificadorIds)->whereNull('retirado_en')->orderBy('insumo_id')->get() as $efecto) {
            $efectos[$efecto->modificador_id][$efecto->insumo_id] = $efecto->delta_mil;
        }

        return $efectos;
    }
}
