<?php

namespace Pos\Infrastructure\Configuracion;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;

final class TasasDeLaEmpresa
{
    /** @return array{regimen: string|null, igv_tasa_bp: int|null, icbper_monto_cent: int|null, vigente_desde: string|null, vigente_hasta: string|null} */
    public static function en(string $fecha): array
    {
        $regimen = DB::table('empresa_regimen')->where('tenant_id', Tenancy::actual())->where('vigente_desde', '<=', $fecha)
            ->orderByDesc('vigente_desde')->value('regimen');
        $igv = $regimen === null ? null : self::tasa((string) $regimen, $fecha);

        return [
            'regimen' => $regimen,
            'igv_tasa_bp' => $igv->tasa_bp ?? null,
            'icbper_monto_cent' => self::tasa('icbper', $fecha)->monto_unidad_cent ?? null,
            'vigente_desde' => $igv->vigente_desde ?? null,
            'vigente_hasta' => $igv->vigente_hasta ?? null,
        ];
    }

    /** @return list<array{regimen: string, vigente_desde: string}> */
    public static function regimenes(): array
    {
        return array_values(DB::table('empresa_regimen')->where('tenant_id', Tenancy::actual())->orderByDesc('vigente_desde')
            ->get(['regimen', 'vigente_desde'])
            ->map(fn (object $fila): array => ['regimen' => (string) $fila->regimen, 'vigente_desde' => (string) $fila->vigente_desde])->all());
    }

    public static function hayTasa(string $regimen, string $fecha): bool
    {
        return self::tasa($regimen, $fecha) !== null;
    }

    private static function tasa(string $regimen, string $fecha): ?object
    {
        return DB::table('tasa_impuesto')->where('regimen', $regimen)->where('vigente_desde', '<=', $fecha)->orderByDesc('vigente_desde')->first();
    }
}
