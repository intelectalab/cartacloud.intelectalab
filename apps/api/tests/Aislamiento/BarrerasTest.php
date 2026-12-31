<?php

use Core\Auth\Interno\EquipoInterno;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Aislamiento\Modelos\LocalDePrueba;

conDosEmpresas();
beforeEach(fn () => Tenancy::fijar($this->a->id));

const PERMISO_DENEGADO = '42501';
const RELACION_INEXISTENTE = '23503';

function codigoDeRechazo(Closure $accion): string
{
    try {
        $accion();
    } catch (QueryException $error) {
        return (string) $error->getCode();
    }

    return 'aceptado';
}

it('sin el filtro, el modelo solo ve filas propias', function () {
    expect(LocalDePrueba::withoutGlobalScopes()->pluck('id')->all())->toBe([$this->a->localId]);
});

it('una consulta directa solo ve filas propias', function (string $tabla, string $dato) {
    expect(array_column(DB::select("select id from $tabla"), 'id'))->toBe([$this->a->$dato]);
})->with([
    ['local', 'localId'], ['ambiente', 'ambienteId'], ['mesa', 'mesaId'],
    ['caja', 'cajaId'], ['venta', 'ventaId'], ['empresa', 'id'],
]);

it('una consulta directa a la bitácora solo ve filas propias', function () {
    expect(DB::table('auditoria')->pluck('tenant_id')->all())->toBe([$this->a->id]);
});

it('no modifica un registro ajeno', function () {
    $sql = 'update local set nombre = ? where id = ?';

    expect(DB::update($sql, ['Cambiado', $this->b->localId]))->toBe(0)
        ->and(DB::update($sql, ['Cambiado', $this->a->localId]))->toBe(1);
});

it('no modifica los datos de otra empresa', function () {
    expect(DB::update('update empresa set nombre_comercial = ? where id = ?', ['Cambiado', $this->b->id]))->toBe(0);
});

it('no entrega un registro propio a otra empresa', function () {
    expect(codigoDeRechazo(fn () => DB::update('update local set tenant_id = ?', [$this->b->id])))->toBe(PERMISO_DENEGADO);
});

it('la base rechaza un insert masivo', function (Closure $empresa) {
    $datos = ['nombre' => 'Nuevo', 'direccion' => 'Jr. Nuevo 456', ...$empresa->call($this)];

    expect(codigoDeRechazo(fn () => LocalDePrueba::insert([$datos])))->toBe(PERMISO_DENEGADO);
})->with([
    'para otra empresa' => [fn () => ['tenant_id' => $this->b->id]],
    'sin empresa' => [fn () => []],
]);

it('la relación impide enlazar una caja con un local ajeno', function () {
    $dueno = DB::connection('dueno');
    $dueno->beginTransaction();
    try {
        $dueno->select("select set_config('app.tenant_id', ?, true)", [(string) $this->a->id]);
        $crear = fn (int $localId) => fn () => $dueno->table('caja')
            ->insert(['tenant_id' => $this->a->id, 'local_id' => $localId, 'nombre' => 'Caja 2']);

        expect(codigoDeRechazo($crear($this->a->localId)))->toBe('aceptado')
            ->and(codigoDeRechazo($crear($this->b->localId)))->toBe(RELACION_INEXISTENTE);
    } finally {
        $dueno->rollBack();
    }
});

it('la relación impide enlazar una venta con una caja ajena', function () {
    expect(codigoDeRechazo(fn () => DB::update('update venta set caja_id = ?', [$this->b->cajaId])))
        ->toBe(RELACION_INEXISTENTE);
});

it('la aplicación no tiene permiso para', function (string $sql) {
    expect(codigoDeRechazo(fn () => DB::statement($sql)))->toBe(PERMISO_DENEGADO);
})->with([
    'consultar una partición' => 'select * from venta_2026_12',
    'borrar un registro propio' => 'delete from local',
    'modificar la bitácora' => "update auditoria set accion = 'otra'",
    'borrar la bitácora' => 'delete from auditoria',
    'vaciar la bitácora' => 'truncate auditoria',
    'vaciar una partición de la bitácora' => 'truncate auditoria_2026_12',
    'crear una empresa' => "insert into empresa (core_tenant_id, ruc, razon_social, plan) values (1, '20333333333', 'X', 'local')",
    'borrar una alerta interna' => 'delete from alerta_local',
    'quitar la seguridad' => 'alter table local disable row level security',
]);

it('dos empresas pueden usar el mismo identificador de operación en tarjetas de regalo', function () {
    $operacion = '0190a000-0000-7000-8000-000000000001';
    $consumir = function () use ($operacion) {
        $tenant = ['tenant_id' => Tenancy::actual()];
        $tarjeta = DB::table('tarjeta_regalo')->insertGetId([...$tenant, 'codigo' => (string) Str::uuid()]);

        return DB::table('tarjeta_regalo_movimiento')->insert([
            ...$tenant, 'tarjeta_id' => $tarjeta, 'tipo' => 'consumo', 'monto_cent' => -100, 'operacion_uuid' => $operacion,
        ]);
    };

    expect($consumir())->toBeTrue()
        ->and(Tenancy::ejecutarComo($this->b->id, $consumir))->toBeTrue()
        ->and(codigoDeRechazo($consumir))->toBe('23505');
});

it('un restaurante no ve ni escribe las alertas del equipo ni cambia los feriados', function () {
    $alerta = ['empresa_id' => $this->a->id, 'local_id' => $this->a->localId, 'tipo' => 'sin_facturar_3_dias'];
    EquipoInterno::ejecutar(fn () => DB::table('alerta_local')->insert($alerta));

    expect(DB::table('alerta_local')->count())->toBe(0)
        ->and(DB::table('alerta_local')->update(['nota' => 'x']))->toBe(0)
        ->and(DB::table('feriado')->update(['nombre' => 'x']))->toBe(0)
        ->and(codigoDeRechazo(fn () => DB::table('feriado')->insert(['fecha' => '2030-01-01', 'nombre' => 'x'])))->toBe('42501');
});
