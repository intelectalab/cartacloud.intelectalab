<?php

namespace Pos\Application\Canales;

use Core\Audit\Bitacora;
use Core\Auth\PersonaActual;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Canales\EnlacePublico;
use Pos\Infrastructure\Configuracion\Ambiente;
use Pos\Infrastructure\Configuracion\Mesa;
use Pos\Infrastructure\Permisos\Local;

final class AdministrarEnlaces
{
    private const array DEL_LOCAL = ['local', 'autopedido', 'listos'];

    public static function completar(int $localId): int
    {
        return DB::transaction(function () use ($localId): int {
            Local::query()->lock('for no key update')->findOrFail($localId);
            $vigentes = EnlacePublico::query()->where('local_id', $localId)->whereNull('retirado_en')->get();
            $creados = 0;
            foreach (array_diff(self::DEL_LOCAL, $vigentes->pluck('tipo')->all()) as $tipo) {
                self::crear($localId, $tipo, null);
                $creados++;
            }
            $mesas = Mesa::query()->where('activa', true)->orderBy('id')
                ->whereIn('ambiente_id', Ambiente::query()->select('id')->where('local_id', $localId)->where('activo', true))->pluck('id');
            foreach ($mesas->diff($vigentes->pluck('mesa_id')) as $mesaId) {
                self::crear($localId, 'mesa', (int) $mesaId);
                $creados++;
            }
            if ($creados > 0) {
                Bitacora::registrar(AccionDeCanales::CrearEnlaces, 'local', $localId, ['cantidad' => $creados], $localId);
            }

            return $creados;
        });
    }

    public static function renovar(int $enlaceId, string $motivo): EnlacePublico
    {
        return DB::transaction(function () use ($enlaceId, $motivo): EnlacePublico {
            $anterior = EnlacePublico::query()->whereNull('retirado_en')->lockForUpdate()->findOrFail($enlaceId);
            $anterior->update(['retirado_en' => DB::raw('now()'), 'retirado_por' => PersonaActual::id(), 'retirado_motivo' => $motivo]);
            $nuevo = self::crear($anterior->local_id, $anterior->tipo, $anterior->mesa_id);
            Bitacora::registrar(AccionDeCanales::RenovarEnlace, 'enlace_publico', $nuevo->id, ['motivo' => $motivo, 'anterior_id' => $anterior->id], $anterior->local_id);

            return $nuevo;
        });
    }

    private static function crear(int $localId, string $tipo, ?int $mesaId): EnlacePublico
    {
        return EnlacePublico::query()->create(['local_id' => $localId, 'tipo' => $tipo, 'mesa_id' => $mesaId, 'codigo' => DireccionPublica::codigo()]);
    }
}
