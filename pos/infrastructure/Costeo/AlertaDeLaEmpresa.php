<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class AlertaDeLaEmpresa
{
    public function umbralBp(): int
    {
        return (int) $this->empresa()->value('alerta_precio_bp');
    }

    public function cambiar(int $umbralBp): int
    {
        $anterior = (int) $this->empresa()->lockForUpdate()->value('alerta_precio_bp');
        $this->empresa()->update(['alerta_precio_bp' => $umbralBp]);

        return $anterior;
    }

    private function empresa(): Builder
    {
        return DB::table('empresa')->where('id', Tenancy::actual());
    }
}
