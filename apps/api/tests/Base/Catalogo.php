<?php

namespace Tests\Base;

use Illuminate\Support\Facades\DB;

final class Catalogo
{
    public const array TABLAS_SIN_TENANT = [
        'alergeno', 'alerta_local', 'capacidad', 'empresa', 'feriado',
        'migrations', 'prospecto', 'prospecto_nota', 'sitio_cambio', 'sitio_documento', 'tasa_impuesto',
    ];

    public const array TABLAS_DE_ACCESO = [
        'nucleo.correo_conexion', 'nucleo.correo_envio', 'nucleo.cuenta', 'nucleo.enlace_de_acceso', 'nucleo.ia_clave', 'nucleo.ia_modelo', 'nucleo.membresia', 'nucleo.operador', 'nucleo.sesion',
    ];

    private const string TABLAS = <<<'SQL'
        with tabla as (
            select c.oid, c.relname::text as nombre, c.relispartition as es_particion,
                c.relrowsecurity as protegida, c.relforcerowsecurity as obligatoria,
                (select attnum from pg_attribute
                    where attrelid = c.oid and attname = 'tenant_id' and not attisdropped) as columna_tenant
            from pg_class c
            where c.relnamespace = 'public'::regnamespace and c.relkind in ('r', 'p')
        )
        SQL;

    /** @return list<string> */
    public static function sinProteccion(string $conexion = 'pgsql'): array
    {
        return self::nombres($conexion, <<<'SQL'
            select nombre from tabla
            where columna_tenant is not null and not es_particion and not (protegida and obligatoria)
            SQL);
    }

    /** @return list<string> */
    public static function conPoliticaDistinta(string $conexion = 'pgsql'): array
    {
        return self::nombres($conexion, <<<'SQL'
            , esperada as (select '(tenant_id = (NULLIF(current_setting(''app.tenant_id''::text, true), ''''::text))::bigint)' as expresion)
            select nombre from tabla, esperada
            where columna_tenant is not null and not es_particion and (
                select count(*) = 1 and bool_and(cmd = 'ALL' and qual = expresion and with_check = expresion)
                from pg_policies where schemaname = 'public' and tablename = nombre
            ) is not true
            SQL);
    }

    /** @return list<string> */
    public static function relacionesSinTenant(string $conexion = 'pgsql'): array
    {
        return self::nombres($conexion, <<<'SQL'
            select origen.nombre || '.' || r.conname from pg_constraint r
            join tabla origen on origen.oid = r.conrelid
            join tabla destino on destino.oid = r.confrelid
            where r.contype = 'f' and r.conparentid = 0
                and origen.columna_tenant is not null and destino.columna_tenant is not null
                and not exists (
                    select from unnest(r.conkey, r.confkey) as par(desde, hasta)
                    where par.desde = origen.columna_tenant and par.hasta = destino.columna_tenant
                )
            SQL);
    }

    /** @return list<string> */
    public static function indicesSinTenantPrimero(string $conexion = 'pgsql'): array
    {
        return self::nombres($conexion, <<<'SQL'
            select i.indexrelid::regclass::text from pg_index i
            join tabla on tabla.oid = i.indrelid
            where columna_tenant is not null and not es_particion
                and i.indnkeyatts > 1 and i.indkey[0] <> columna_tenant
            SQL);
    }

    /** @return list<string> */
    public static function tablasSinTenant(string $conexion = 'pgsql'): array
    {
        return self::nombres($conexion, 'select nombre from tabla where columna_tenant is null');
    }

    /** @return list<string> */
    public static function bitacoraQueSePuedeVaciar(string $conexion = 'pgsql'): array
    {
        return self::nombres($conexion, <<<'SQL'
            select nombre from tabla
            where oid in (select relid from pg_partition_tree('auditoria'))
                and not exists (
                    select from pg_trigger
                    where tgrelid = tabla.oid and tgfoid = 'auditoria_inmutable'::regproc
                        and tgtype & 32 = 32 and tgtype & 2 = 2 and tgenabled = 'O'
                )
            SQL);
    }

    /** @return list<string> */
    private static function nombres(string $conexion, string $consulta): array
    {
        $filas = DB::connection($conexion)->select(self::TABLAS."\n$consulta");
        $nombres = array_map(fn (object $fila) => (string) current((array) $fila), $filas);
        sort($nombres);

        return $nombres;
    }
}
