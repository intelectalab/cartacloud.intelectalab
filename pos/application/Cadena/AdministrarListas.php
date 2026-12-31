<?php

namespace Pos\Application\Cadena;

use BackedEnum;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Cadena\ItemDePlantilla;
use Pos\Infrastructure\Cadena\Plantilla;

final class AdministrarListas
{
    /** @param  list<array<string, mixed>>  $items */
    public static function crear(string $nombre, string $momento, array $items): Plantilla
    {
        return DB::transaction(function () use ($nombre, $momento, $items): Plantilla {
            $plantilla = Plantilla::query()->create(['nombre' => trim($nombre), 'momento' => $momento]);
            self::guardarItems($plantilla->id, $items);
            Bitacora::registrar(AccionDeCadena::CrearPlantilla, 'lista', $plantilla->id, ['nombre' => $plantilla->nombre, 'momento' => $momento, 'items' => count($items)]);

            return $plantilla->refresh();
        });
    }

    /** @param  list<array<string, mixed>>|null  $items */
    public static function editar(int $id, ?string $nombre, ?array $items): Plantilla
    {
        return DB::transaction(function () use ($id, $nombre, $items): Plantilla {
            $plantilla = Plantilla::query()->lockForUpdate()->findOrFail($id);
            $antes = $plantilla->nombre;
            if ($nombre !== null) {
                $plantilla->update(['nombre' => trim($nombre)]);
            }
            $cambiados = $items === null ? 0 : self::guardarItems($id, $items);
            if ($antes !== $plantilla->nombre || $cambiados > 0) {
                Bitacora::registrar(AccionDeCadena::EditarPlantilla, 'lista', $id, ['antes' => $antes, 'despues' => $plantilla->nombre, 'items_cambiados' => $cambiados]);
            }

            return $plantilla;
        });
    }

    public static function archivar(int $id, string $motivo): void
    {
        self::cambiar($id, false, AccionDeCadena::ArchivarPlantilla, ['motivo' => $motivo]);
    }

    public static function reactivar(int $id): void
    {
        self::cambiar($id, true, AccionDeCadena::ReactivarPlantilla);
    }

    /** @param  array<string, mixed>  $detalle */
    private static function cambiar(int $id, bool $activa, BackedEnum $accion, array $detalle = []): void
    {
        DB::transaction(function () use ($id, $activa, $accion, $detalle): void {
            $plantilla = Plantilla::query()->lockForUpdate()->findOrFail($id);
            if ($plantilla->activa !== $activa) {
                $plantilla->update(['activa' => $activa]);
                Bitacora::registrar($accion, 'lista', $id, ['nombre' => $plantilla->nombre, ...$detalle]);
            }
        });
    }

    /** @param  list<array<string, mixed>>  $items */
    private static function guardarItems(int $plantillaId, array $items): int
    {
        $vigentes = ItemDePlantilla::query()->where('plantilla_id', $plantillaId)->whereNull('retirado_en')->get()->keyBy('id');
        $cambiados = 0;
        $siguen = [];
        foreach ($items as $orden => $item) {
            $datos = [
                'texto' => trim((string) $item['texto']), 'obligatorio' => (bool) $item['obligatorio'],
                'exige_foto' => (bool) $item['exige_foto'], 'peso' => (int) $item['peso'], 'orden' => $orden,
            ];
            $id = $item['id'] ?? null;
            $actual = $id === null ? null : ($vigentes->get($id) ?? throw Problema::de(CodigoDeError::RelacionInvalida));
            if ($actual !== null && $actual->only(array_keys($datos)) === $datos) {
                $siguen[] = $actual->id;

                continue;
            }
            ItemDePlantilla::query()->create(['plantilla_id' => $plantillaId, ...$datos]);
            $cambiados++;
        }
        $retirados = $vigentes->keys()->diff($siguen);
        ItemDePlantilla::query()->whereKey($retirados->all())->update(['retirado_en' => DB::raw('now()')]);

        return $cambiados + $retirados->count();
    }
}
