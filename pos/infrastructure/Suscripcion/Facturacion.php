<?php

namespace Pos\Infrastructure\Suscripcion;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;

final class Facturacion
{
    private const string ULTIMO_DIA = <<<'SQL'
        select ((c.emitido_en at time zone e.zona_horaria) - l.hora_corte::interval)::date::text as dia
        from comprobante c
        join empresa e on e.id = c.tenant_id
        join local l on l.tenant_id = c.tenant_id and l.id = c.local_id
        where c.tenant_id = ? and c.local_id = ? and c.tipo in ('01', '03')
        order by c.emitido_en desc limit 1
        SQL;

    public static function ultimoDia(int $localId): ?string
    {
        $dia = DB::selectOne(self::ULTIMO_DIA, [Tenancy::actual(), $localId])?->dia;

        return is_string($dia) ? $dia : null;
    }
}
