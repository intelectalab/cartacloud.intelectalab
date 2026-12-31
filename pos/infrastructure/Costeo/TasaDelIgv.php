<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;

final class TasaDelIgv
{
    public function vigente(string $fecha): ?int
    {
        $tasa = DB::table('tasa_impuesto')
            ->where('regimen', DB::table('empresa_regimen')->select('regimen')->where('tenant_id', Tenancy::actual())
                ->where('vigente_desde', '<=', $fecha)->orderByDesc('vigente_desde')->limit(1))
            ->where('vigente_desde', '<=', $fecha)->orderByDesc('vigente_desde')->value('tasa_bp');

        return $tasa === null ? null : (int) $tasa;
    }
}
