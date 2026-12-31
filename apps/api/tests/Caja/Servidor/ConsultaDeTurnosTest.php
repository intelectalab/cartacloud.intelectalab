<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Domain\Permisos\RolDeFabrica;
use Tests\Acceso\Entrada;
use Tests\Caja\Servidor\TurnoDePrueba;

conDosEmpresas();

beforeEach(function () {
    $this->ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Administrador);
    $this->eva = Entrada::persona($this->a->id, 'Eva', RolDeFabrica::Supervisor, $this->a->localId);
    $this->caro = Entrada::persona($this->a->id, 'Caro', RolDeFabrica::Cajero, $this->a->localId);
    $this->turno = TurnoDePrueba::abrir($this->a, $this->caro);
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('venta')->update(['estado' => 'cobrada']));
    $this->turno->cobrar('efectivo', 5000);
    $this->turno->mover('egreso', 1000);
    $this->rango = 'desde=2026-12-30&hasta=2026-12-30';
});

function consultarCaja(string $ruta, string $quien = 'Eva')
{
    return test()->withToken(Entrada::token($quien))->getJson("v1/$ruta");
}

function cerrarConFaltante(): void
{
    $declarado = array_map(fn (string $forma) => ['forma_pago' => $forma, 'monto_cent' => $forma === 'efectivo' ? 23000 : 0], ['efectivo', 'tarjeta', 'yape', 'plin', 'transferencia', 'tarjeta_regalo']);
    test()->withToken(Entrada::token('Eva'))->postJson('v1/turnos/'.test()->turno->id.'/cierre', [
        'declarado' => $declarado, 'cola_pendiente' => 0, 'autorizacion_id' => test()->turno->autorizacion(test()->eva),
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertOk()->assertJson(['estado' => 'cerrado']);
}

it('no adelanta lo esperado de un turno abierto', function () {
    $id = $this->turno->id;
    $turno = consultarCaja("turnos/$id")->assertOk()->assertJson(['estado' => 'abierto', 'abrio' => 'Caro', 'caja' => 'Caja 1', 'fondo_cent' => 20000, 'declaraciones' => []]);

    expect($turno->json('esperado_cent'))->toBeNull()
        ->and($turno->json('movimientos.*.monto_cent'))->toBe([1000])
        ->and(consultarCaja("turnos?local_id={$this->a->localId}&$this->rango&estado=abierto")->json('datos.*.id'))->toBe([$id])
        ->and(consultarCaja("turnos?local_id={$this->a->localId}&$this->rango&estado=cerrado")->json('datos'))->toBe([])
        ->and(consultarCaja("turnos?local_id={$this->a->localId}&desde=2026-12-29&hasta=2026-12-29")->json('datos'))->toBe([]);
});

it('muestra el arqueo de un turno cerrado', function () {
    cerrarConFaltante();
    $turno = consultarCaja("turnos/{$this->turno->id}")->assertOk()
        ->assertJson(['esperado_cent' => 24000, 'declarado_cent' => 23000, 'diferencia_cent' => -1000, 'cerro' => 'Eva', 'autorizo' => 'Eva']);
    $efectivo = collect($turno->json('declaraciones.0.por_forma'))->firstWhere('forma_pago', 'efectivo');

    expect($efectivo)->toBe(['forma_pago' => 'efectivo', 'esperado_cent' => 24000, 'declarado_cent' => 23000, 'diferencia_cent' => -1000])
        ->and($turno->json('declaraciones.0.declaro'))->toBe('Eva');
});

it('dice qué cajas están abiertas y con qué equipo', function () {
    $caja = fn () => consultarCaja("reportes/cajas?local_id={$this->a->localId}")->assertOk()->json('datos.0');
    expect($caja())->toMatchArray(['nombre' => 'Caja 1', 'local' => 'Centro', 'turno_id' => $this->turno->id, 'abrio' => 'Caro', 'equipo' => 'Caja 1', 'ultimo_contacto' => null]);
    cerrarConFaltante();
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('dispositivo')->update(['revocado_en' => now(), 'revocado_motivo' => 'Perdido']));
    expect($caja())->toMatchArray(['turno_id' => null, 'abrio' => null, 'equipo' => null]);
});

it('solo consulta quien ve reportes de ese local', function () {
    $otro = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('local')->insertGetId(['tenant_id' => $this->a->id, 'nombre' => 'Sur', 'direccion' => 'Av. 2']));
    Entrada::persona($this->a->id, 'Olga', RolDeFabrica::Supervisor, $otro);
    foreach (["turnos?local_id={$this->a->localId}", "reportes/cajas?local_id={$this->a->localId}", "turnos/{$this->turno->id}"] as $ruta) {
        consultarCaja($ruta, 'Caro')->assertForbidden();
        consultarCaja($ruta, 'Olga')->assertForbidden();
        consultarCaja($ruta, 'Ana')->assertOk();
    }
    consultarCaja('turnos/otro', 'Ana')->assertNotFound();
    consultarCaja('turnos')->assertForbidden();
    consultarCaja('reportes/cajas')->assertForbidden();
});
