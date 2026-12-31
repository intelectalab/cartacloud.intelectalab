<?php

namespace Pos\Application\Configuracion;

use Core\Audit\Bitacora;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Configuracion\Personalizacion;

final class Personalizar
{
    private const string IMAGEN = 'data:';

    /** @param  array<string, string|null>  $valores */
    public static function guardar(string $seccion, array $valores): void
    {
        DB::transaction(function () use ($seccion, $valores): void {
            Personalizacion::query()->insertOrIgnore(['tenant_id' => Tenancy::actual(), 'seccion' => $seccion, 'valores' => '{}']);
            $guardada = Personalizacion::query()->where('seccion', $seccion)->lockForUpdate()->firstOrFail();
            $antes = $guardada->valores;
            $cambios = array_filter($valores, fn (?string $valor, string $clave): bool => $valor !== ($antes[$clave] ?? null), ARRAY_FILTER_USE_BOTH);
            if ($cambios === []) {
                return;
            }
            $guardada->update(['valores' => [...$antes, ...$cambios]]);
            Bitacora::registrar(AccionDeConfiguracion::Personalizar, 'personalizacion', $guardada->id, [
                'seccion' => $seccion,
                'antes' => array_map(self::resumir(...), array_intersect_key($antes, $cambios)),
                'despues' => array_map(self::resumir(...), $cambios),
            ]);
        });
    }

    private static function resumir(?string $valor): ?string
    {
        return $valor !== null && str_starts_with($valor, self::IMAGEN) ? 'imagen '.substr(hash('sha256', $valor), 0, 12) : $valor;
    }
}
