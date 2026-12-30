<?php

use Illuminate\Support\Facades\DB;
use Tests\Base\Catalogo;

const INDICES_DE_TABLAS_PARTICIONADAS = ['auditoria_pkey', 'movimiento_inventario_pkey', 'venta_pkey'];

function alterandoElEsquema(string $sql, Closure $revisar): void
{
    $dueno = DB::connection('dueno');
    $dueno->beginTransaction();
    try {
        $dueno->unprepared($sql);
        $revisar();
    } finally {
        $dueno->rollBack();
    }
}

it('se niega a borrar una base que no es de pruebas', function () {
    expect(fn () => $this::exigirBaseDePruebas('cartacloud'))->toThrow(RuntimeException::class)
        ->and(fn () => $this::exigirBaseDePruebas('cartacloud_pruebas'))->not->toThrow(RuntimeException::class);
});

it('toda tabla con tenant_id tiene seguridad por filas obligatoria', function () {
    expect(Catalogo::sinProteccion())->toBe([]);
});

it('toda tabla con tenant_id tiene solo la política de su empresa', function () {
    expect(Catalogo::conPoliticaDistinta())->toBe([]);
});

it('toda relación entre tablas de negocio incluye tenant_id', function () {
    expect(Catalogo::relacionesSinTenant())->toBe([]);
});

it('todo índice compuesto empieza por tenant_id', function () {
    expect(Catalogo::indicesSinTenantPrimero())->toBe(INDICES_DE_TABLAS_PARTICIONADAS);
});

it('las tablas sin tenant_id son solo las conocidas', function () {
    expect(Catalogo::tablasSinTenant())->toBe(Catalogo::TABLAS_SIN_TENANT);
});

it('toda partición de la bitácora impide vaciarla', function () {
    expect(Catalogo::bitacoraQueSePuedeVaciar())->toBe([]);
});

it('el dueño no puede cambiar ni vaciar la bitácora', function (string $sql) {
    alterandoElEsquema(
        "insert into empresa (core_tenant_id, ruc, razon_social, plan) values (999, '20999999999', 'Prueba', 'local');
        select set_config('app.tenant_id', max(id)::text, true) from empresa;
        insert into auditoria (tenant_id, accion) select max(id), 'prueba' from empresa;",
        function () use ($sql) {
            expect(fn () => DB::connection('dueno')->unprepared($sql))->toThrow(PDOException::class, 'append-only');
        },
    );
})->with([
    'truncate auditoria',
    'truncate auditoria_2026_12',
    'truncate auditoria_default',
    'update auditoria set accion = \'otra\'',
    'delete from auditoria',
]);

it('detecta una tabla que pierde la seguridad obligatoria', function () {
    alterandoElEsquema('alter table local no force row level security', function () {
        expect(Catalogo::sinProteccion('dueno'))->toBe(['local']);
    });
});

it('detecta una política que abre la tabla', function () {
    alterandoElEsquema('create policy abierta on local using (true)', function () {
        expect(Catalogo::conPoliticaDistinta('dueno'))->toBe(['local']);
    });
});

it('detecta una tabla nueva sin protección, con relación e índice sin empresa', function () {
    alterandoElEsquema(
        'create table nueva (tenant_id bigint not null, local_id bigint references local(id), orden int);
        create index ix_nueva on nueva (local_id, tenant_id);',
        function () {
            expect(Catalogo::sinProteccion('dueno'))->toBe(['nueva'])
                ->and(Catalogo::conPoliticaDistinta('dueno'))->toBe(['nueva'])
                ->and(Catalogo::relacionesSinTenant('dueno'))->toBe(['nueva.nueva_local_id_fkey'])
                ->and(Catalogo::indicesSinTenantPrimero('dueno'))->toContain('ix_nueva');
        },
    );
});

it('detecta una relación con las columnas de empresa cruzadas', function () {
    alterandoElEsquema(
        'alter table caja add constraint cruzada foreign key (local_id, tenant_id) references local (tenant_id, id)',
        function () {
            expect(Catalogo::relacionesSinTenant('dueno'))->toBe(['caja.cruzada']);
        },
    );
});

it('detecta una tabla global nueva', function () {
    alterandoElEsquema('create table global_nueva (id bigint)', function () {
        expect(Catalogo::tablasSinTenant('dueno'))->toContain('global_nueva');
    });
});

it('detecta una partición nueva de la bitácora que se puede vaciar', function () {
    alterandoElEsquema(
        "create table auditoria_2027_02 partition of auditoria for values from ('2027-02-01') to ('2027-03-01')",
        function () {
            expect(Catalogo::bitacoraQueSePuedeVaciar('dueno'))->toBe(['auditoria_2027_02']);
        },
    );
});
