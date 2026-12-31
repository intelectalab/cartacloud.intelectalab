<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pos\Domain\Permisos\RolDeFabrica;
use Tests\Acceso\Entrada;
use Tests\Caja\Servidor\TurnoDePrueba;
use Tests\Personal\Servidor\PersonalDePrueba;

conDosEmpresas();

beforeEach(function () {
    $this->otro = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('local')->insertGetId(['tenant_id' => $this->a->id, 'nombre' => 'Sur', 'direccion' => 'Av. 2']));
    $this->ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Administrador);
    $this->sara = Entrada::persona($this->a->id, 'Sara', RolDeFabrica::Administrador, $this->a->localId);
    $this->leo = Entrada::persona($this->a->id, 'Leo', RolDeFabrica::Mozo, $this->a->localId);
    $this->mia = Entrada::persona($this->a->id, 'Mia', RolDeFabrica::Cocina, $this->a->localId);
    Tenancy::ejecutarComo($this->a->id, function () {
        DB::table('usuario')->where('id', $this->leo)->update(['puesto' => 'Mozo']);
        DB::table('usuario')->where('id', $this->mia)->update(['puesto' => 'Cocina']);
        DB::table('usuario_local')->update(['otorgada_en' => '2026-11-01 12:00+00']);
    });
    PersonalDePrueba::jornada($this->a, $this->leo, '2026-12-14 12:00', '2026-12-14 18:00');
    PersonalDePrueba::jornada($this->a, $this->mia, '2026-12-14 12:00', '2026-12-14 15:00');
    PersonalDePrueba::venta($this->a, '2026-12-14', ['recargo_cent' => 900], 1000);
    PersonalDePrueba::venta($this->a, '2026-12-14', ['recargo_cent' => 7000, 'estado' => 'anulada'], 7000);
    PersonalDePrueba::venta($this->a, '2026-12-14', ['recargo_cent' => 7000], 7000, $this->otro);
    $this->pedido = ['local_id' => $this->a->localId, 'desde' => '2026-12-14', 'hasta' => '2026-12-14', 'regla' => 'horas'];
});

function liquidar(string $ruta, array $datos, string $quien = 'Ana'): TestResponse
{
    return test()->withToken(Entrada::token($quien))->postJson("v1/liquidaciones/$ruta", $datos, ['Idempotency-Key' => (string) Str::uuid()]);
}

function impedimentos(array $cambios = [], string $tipo = 'propinas'): array
{
    return liquidar("$tipo/calculo", [...test()->pedido, ...$cambios])->assertOk()->json('impedimentos.*.codigo');
}

it('reparte la propina según la regla', function (array $cambios, array $montos) {
    $calculo = liquidar('propinas/calculo', [...$this->pedido, ...$cambios])->assertOk()->assertJson(['pozo_cent' => 1000, 'impedimentos' => []]);

    expect($calculo->json('lineas.*.nombre'))->toBe(['Leo', 'Mia'])->and($calculo->json('lineas.*.monto_cent'))->toBe($montos);
})->with([
    'por horas' => [[], [667, 333]],
    'en partes iguales' => [['regla' => 'partes_iguales'], [500, 500]],
    'por puesto' => [['regla' => 'horas_ponderadas', 'factores' => [['puesto' => 'Cocina', 'factor_bp' => 20000]]], [500, 500]],
]);

it('reparte el recargo entre todo el personal del local', function () {
    $calculo = liquidar('recargos/calculo', $this->pedido)->assertOk()->assertJson(['pozo_cent' => 900, 'impedimentos' => []]);

    expect($calculo->json('lineas.*.nombre'))->toBe(['Leo', 'Mia', 'Sara'])->and($calculo->json('lineas.*.monto_cent'))->toBe([600, 300, 0]);
});

it('no incluye en el recargo a quien ya no trabajaba', function () {
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('usuario')->where('id', $this->sara)->update(['desactivado_en' => '2026-12-01 12:00+00', 'activo' => false]));

    expect(liquidar('recargos/calculo', $this->pedido)->json('lineas.*.nombre'))->toBe(['Leo', 'Mia']);
});

it('cierra el reparto y no deja cambiarlo ni repetirlo', function () {
    $calculo = liquidar('propinas/calculo', $this->pedido, 'Sara')->json();
    $id = liquidar('propinas', [...$this->pedido, 'revision' => $calculo['revision']], 'Sara')->assertCreated()
        ->assertJson(['pozo_cent' => 1000, 'cerro' => 'Sara', 'local' => 'Centro'])->json('id');
    PersonalDePrueba::venta($this->a, '2026-12-14', [], 250);
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('usuario')->where('id', $this->leo)->update(['nombre' => 'Otro nombre']));
    $token = Entrada::token('Sara');
    $guardada = $this->withToken($token)->getJson("v1/liquidaciones/propinas/$id")->assertOk();

    expect($guardada->json('lineas'))->toBe($calculo['lineas'])->and($guardada->json('pozo_actual_cent'))->toBe(1250)
        ->and($this->getJson("v1/liquidaciones/propinas?local_id={$this->a->localId}")->json('datos.*.id'))->toBe([$id])
        ->and($this->getJson("v1/liquidaciones/recargos?local_id={$this->a->localId}")->json('datos'))->toBe([])
        ->and(impedimentos())->toBe(['periodo_ya_liquidado'])
        ->and(impedimentos([], 'recargos'))->toBe([])
        ->and(Tenancy::ejecutarComo($this->a->id, fn () => DB::table('auditoria')->where('accion', 'liquidacion.cerrar')->count()))->toBe(1);
    $this->getJson("v1/liquidaciones/recargos/$id")->assertNotFound();
    liquidar('propinas', [...$this->pedido, 'revision' => $calculo['revision']])->assertConflict()->assertJson(['codigo' => 'periodo_ya_liquidado']);
});

it('la base no permite modificar una liquidación', function (string $tabla, string $columna) {
    expect(fn () => Tenancy::ejecutarComo($this->a->id, fn () => DB::table($tabla)->update([$columna => 1])))->toThrow(QueryException::class, 'permission denied');
})->with([['liquidacion', 'pozo_cent'], ['liquidacion_linea', 'monto_cent'], ['costo_hora', 'costo_hora_cent']]);

it('avisa si el reparto cambió después de calcularlo', function () {
    $revision = liquidar('propinas/calculo', $this->pedido)->json('revision');
    PersonalDePrueba::venta($this->a, '2026-12-14', [], 250);
    liquidar('propinas', [...$this->pedido, 'revision' => $revision])->assertConflict()->assertJson(['codigo' => 'reparto_cambio']);
});

it('dice qué falta para repartir', function () {
    expect(impedimentos(['hasta' => now('America/Lima')->format('Y-m-d')]))->toBe(['periodo_abierto'])
        ->and(impedimentos(['desde' => '2026-12-10', 'hasta' => '2026-12-11']))->toBe(['pozo_vacio', 'sin_horas']);
    PersonalDePrueba::marca($this->a, $this->leo, 'entrada', '2026-12-14 20:00');
    expect(impedimentos())->toBe(['marcas_sin_pareja']);
    TurnoDePrueba::abrir($this->a, $this->leo);
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('turno_caja')->update(['dia_operativo' => '2026-12-14']));
    expect(impedimentos())->toBe(['turnos_abiertos', 'marcas_sin_pareja']);
});

it('respeta el permiso de cada reparto y local', function () {
    foreach (['propinas', 'recargos'] as $tipo) {
        liquidar("$tipo/calculo", $this->pedido, 'Leo')->assertForbidden();
        liquidar("$tipo/calculo", [...$this->pedido, 'local_id' => $this->otro], 'Sara')->assertForbidden();
        liquidar($tipo, [...$this->pedido, 'local_id' => $this->otro, 'revision' => 'x'], 'Sara')->assertForbidden();
        liquidar("$tipo/calculo", [...$this->pedido, 'local_id' => $this->b->localId])->assertUnprocessable();
        $this->withToken(Entrada::token('Sara'))->getJson("v1/liquidaciones/$tipo")->assertForbidden();
    }
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('rol_capacidad')->where('capacidad', 'recargo.liquidar')->update(['retirada_en' => now(), 'retirada_motivo' => 'Prueba']));
    liquidar('propinas/calculo', $this->pedido, 'Sara')->assertOk();
    liquidar('recargos/calculo', $this->pedido, 'Sara')->assertForbidden();
});

it('no muestra un reparto de otro local', function () {
    PersonalDePrueba::jornada($this->a, $this->ana, '2026-12-14 12:00', '2026-12-14 18:00', $this->otro);
    $pedido = [...$this->pedido, 'local_id' => $this->otro];
    $revision = liquidar('propinas/calculo', $pedido)->assertOk()->json('revision');
    $id = liquidar('propinas', [...$pedido, 'revision' => $revision])->assertCreated()->json('id');

    $this->withToken(Entrada::token('Sara'))->getJson("v1/liquidaciones/propinas/$id")->assertForbidden();
    $this->getJson("v1/liquidaciones/propinas?local_id=$this->otro")->assertForbidden();
});
