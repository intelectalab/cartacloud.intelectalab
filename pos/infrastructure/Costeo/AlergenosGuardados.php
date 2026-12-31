<?php

namespace Pos\Infrastructure\Costeo;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class AlergenosGuardados
{
    /** @return list<array{id: int, codigo: string, nombre: string}> */
    public function todos(): array
    {
        return array_values(DB::table('alergeno')->orderBy('nombre')->get(['id', 'codigo', 'nombre'])
            ->map(fn (object $fila): array => ['id' => (int) $fila->id, 'codigo' => (string) $fila->codigo, 'nombre' => (string) $fila->nombre])->all());
    }

    /** @return list<int> */
    public function deInsumo(int $insumoId): array
    {
        return array_values($this->elegidos()->where('insumo_id', $insumoId)->orderBy('alergeno_id')
            ->pluck('alergeno_id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    /**
     * @param  list<int>  $insumos
     * @return list<string>
     */
    public function nombresEn(array $insumos): array
    {
        return array_values(DB::table('alergeno')->whereIn('id', $this->elegidos()->select('alergeno_id')->whereIn('insumo_id', $insumos))
            ->orderBy('nombre')->pluck('nombre')->map(fn (mixed $nombre): string => (string) $nombre)->all());
    }

    /** @param  list<int>  $alergenos */
    public function elegir(int $insumoId, array $alergenos): bool
    {
        $alergenos = array_values(array_unique($alergenos));
        if (DB::table('alergeno')->whereIn('id', $alergenos)->count() !== count($alergenos)) {
            throw Problema::de(CodigoDeError::RelacionInvalida);
        }
        $antes = $this->deInsumo($insumoId);
        $this->elegidos()->where('insumo_id', $insumoId)->whereNotIn('alergeno_id', $alergenos)->update(['activo' => false]);
        DB::table('insumo_alergeno')->upsert(array_map(
            fn (int $alergeno): array => ['tenant_id' => Tenancy::actual(), 'insumo_id' => $insumoId, 'alergeno_id' => $alergeno, 'activo' => true],
            $alergenos,
        ), ['tenant_id', 'insumo_id', 'alergeno_id'], ['activo']);

        return $antes !== $this->deInsumo($insumoId);
    }

    private function elegidos(): Builder
    {
        return DB::table('insumo_alergeno')->where('tenant_id', Tenancy::actual())->where('activo', true);
    }
}
