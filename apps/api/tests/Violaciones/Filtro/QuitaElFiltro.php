<?php

namespace Violaciones\Filtro;

use Core\Auth\Tenancy\TenantScope;
use Illuminate\Support\Facades\DB;
use Violaciones\Modelos\ModeloSinTenant;

final class QuitaElFiltro
{
    public function todas(): mixed
    {
        return ModeloSinTenant::withoutGlobalScope(TenantScope::class)->get();
    }

    public function comoDueno(): mixed
    {
        return DB::connection('dueno')->table('venta')->get();
    }
}
