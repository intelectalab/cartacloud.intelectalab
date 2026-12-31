<?php

namespace Pos\Infrastructure\Suscripcion;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

final class FichaDeEmpresa
{
    private const string RESUMEN = <<<'SQL'
        select e.id, e.ruc, e.razon_social, e.nombre_comercial, e.plan, e.estado_suscripcion, e.mensualidad_cent, e.firmada_en::text, e.creado_en,
            (select count(*) from local l where l.tenant_id = e.id and l.activo) as locales,
            (select max(dia)::text from (
                select ((ultima.emitido_en at time zone e.zona_horaria) - l.hora_corte::interval)::date as dia
                from local l cross join lateral (
                    select c.emitido_en from comprobante c
                    where c.tenant_id = e.id and c.local_id = l.id and c.tipo in ('01', '03')
                    order by c.emitido_en desc limit 1
                ) ultima where l.tenant_id = e.id
            ) dias) as ultimo_dia
        from empresa e where e.id = ?
        SQL;

    /** @return array<string, mixed> */
    public static function resumen(): array
    {
        $empresa = (array) DB::selectOne(self::RESUMEN, [Tenancy::actual()]);

        return [...$empresa, 'creado_en' => self::momento((string) $empresa['creado_en'])];
    }

    /** @return list<array<string, mixed>> */
    public static function locales(): array
    {
        return array_values(DB::table('local')->where('tenant_id', Tenancy::actual())->orderBy('nombre')->orderBy('id')->get(['id', 'nombre', 'direccion', 'activo'])
            ->map(fn (stdClass $local): array => [...(array) $local, 'ultimo_dia' => Facturacion::ultimoDia($local->id)])->all());
    }

    /** @return list<array<string, mixed>> */
    public static function cambios(): array
    {
        return array_values(DB::table('suscripcion_cambio')->where('tenant_id', Tenancy::actual())->orderByDesc('id')
            ->get(['id', 'plan', 'estado', 'mensualidad_cent', 'motivo', 'hecho_por', 'creado_en'])
            ->map(fn (stdClass $cambio): array => [...(array) $cambio, 'creado_en' => self::momento($cambio->creado_en)])->all());
    }

    private static function momento(string $fecha): string
    {
        return Carbon::parse($fecha)->toIso8601ZuluString();
    }
}
