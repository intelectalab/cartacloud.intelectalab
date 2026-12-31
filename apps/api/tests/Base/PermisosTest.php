<?php

use Illuminate\Support\Facades\DB;

const PERMISOS_POR_TABLA = <<<'SQL'
    select c.relname as tabla, c.relispartition as es_particion,
        exists (select from pg_attribute
            where attrelid = c.oid and attname = 'tenant_id' and not attisdropped) as con_tenant,
        array_to_string(array(
            select permiso from unnest(array['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'TRUNCATE', 'REFERENCES', 'TRIGGER'])
                with ordinality as p(permiso, orden)
            where has_table_privilege('cartacloud_app', c.oid, permiso) order by orden
        ), ' ') as permisos,
        array_to_string(array(
            select permiso from unnest(array['SELECT', 'INSERT', 'UPDATE', 'REFERENCES'])
                with ordinality as p(permiso, orden)
            where has_any_column_privilege('cartacloud_app', c.oid, permiso)
                and not has_table_privilege('cartacloud_app', c.oid, permiso) order by orden
        ), ' ') as permisos_por_columna
    from pg_class c
    where c.relnamespace = 'public'::regnamespace and c.relkind in ('r', 'p', 'v', 'm', 'f')
    order by c.relname
    SQL;

function permisosEsperados(object $tabla): string
{
    return match (true) {
        $tabla->es_particion => '',
        in_array($tabla->tabla, ['auditoria', 'arqueo_declaracion', 'arqueo_detalle', 'costo_hora', 'liquidacion', 'liquidacion_linea', 'suscripcion_cambio'], true) => 'SELECT INSERT',
        $tabla->tabla === 'empresa' => 'SELECT UPDATE',
        in_array($tabla->tabla, ['prospecto', 'sitio_documento', 'feriado', 'alerta_local'], true) => 'SELECT INSERT UPDATE',
        in_array($tabla->tabla, ['prospecto_nota', 'sitio_cambio'], true) => 'SELECT INSERT',
        in_array($tabla->tabla, ['tasa_impuesto', 'capacidad', 'alergeno'], true) => 'SELECT',
        $tabla->con_tenant => 'SELECT INSERT UPDATE',
        default => '',
    };
}

it('la aplicación tiene exactamente los permisos acordados en cada tabla', function () {
    $tablas = collect(DB::select(PERMISOS_POR_TABLA));

    expect($tablas->count())->toBeGreaterThan(113)
        ->and($tablas->pluck('permisos', 'tabla')->all())
        ->toBe($tablas->mapWithKeys(fn (object $tabla) => [$tabla->tabla => permisosEsperados($tabla)])->all())
        ->and($tablas->where('permisos_por_columna', '!==', '')->pluck('tabla')->all())->toBe([]);
});

it('ninguna tabla admite borrar ni vaciar', function () {
    $tablas = collect(DB::select(PERMISOS_POR_TABLA));

    expect($tablas->filter(fn (object $tabla) => str_contains($tabla->permisos, 'SELECT')))->not->toBeEmpty()
        ->and($tablas->filter(fn (object $tabla) => preg_match('/DELETE|TRUNCATE/', $tabla->permisos))->all())->toBe([]);
});

it('el usuario de la aplicación no puede saltarse la seguridad', function () {
    $usuario = DB::selectOne(<<<'SQL'
        select current_user as nombre, rolsuper, rolbypassrls, rolcreatedb, rolcreaterole,
            has_schema_privilege(oid, 'public', 'CREATE') as crea_tablas,
            (select count(*) from pg_shdepend where refobjid = r.oid and deptype = 'o') as propiedades,
            (select count(*) from pg_auth_members where member = r.oid) as grupos
        from pg_roles r where rolname = current_user
        SQL);

    expect((array) $usuario)->toBe([
        'nombre' => 'cartacloud_app', 'rolsuper' => false, 'rolbypassrls' => false, 'rolcreatedb' => false,
        'rolcreaterole' => false, 'crea_tablas' => false, 'propiedades' => 0, 'grupos' => 0,
    ]);
});

it('solo la aplicación puede listar los identificadores de empresas', function () {
    expect(DB::scalar("select has_function_privilege('cartacloud_app', 'tenants_existentes()', 'EXECUTE')"))->toBeTrue()
        ->and(DB::scalar(<<<'SQL'
            select count(*) from pg_proc, aclexplode(proacl) where proname = 'tenants_existentes' and grantee = 0
            SQL))->toBe(0);
});
