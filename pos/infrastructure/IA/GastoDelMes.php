<?php

namespace Pos\Infrastructure\IA;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;

final class GastoDelMes
{
    private const string GASTO = <<<'SQL'
        select e.id, coalesce(e.nombre_comercial, e.razon_social) as nombre, e.plan, coalesce(c.costo_mc, 0)::bigint as costo_mc,
            (select count(*) from ia_inferencia i where i.tenant_id = e.id and i.resultado = 'ok'
                and i.creado_en >= date_trunc('month', now() at time zone e.zona_horaria) at time zone e.zona_horaria) as respuestas
        from empresa e
        left join ia_consumo_mes c on c.tenant_id = e.id and c.mes = date_trunc('month', now() at time zone e.zona_horaria)::date
        where e.id = ?
        SQL;

    /** @return array{id: int, nombre: string, plan: string, costo_mc: int, respuestas: int, tope_mc: int} */
    public static function deLaEmpresa(): array
    {
        $gasto = DB::selectOne(self::GASTO, [Tenancy::actual()]);

        return [
            'id' => $gasto->id, 'nombre' => $gasto->nombre, 'plan' => $gasto->plan, 'costo_mc' => $gasto->costo_mc,
            'respuestas' => $gasto->respuestas, 'tope_mc' => TopeDePlan::vigente($gasto->plan),
        ];
    }
}
