<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pos\Domain\Permisos\RolDeFabrica;
use Tests\Acceso\Entrada;
use Tests\Caja\Servidor\TurnoDePrueba;

conDosEmpresas();

beforeEach(function () {
    $this->caro = Entrada::persona($this->a->id, 'Caro', RolDeFabrica::Cajero, $this->a->localId);
    $this->rosa = Entrada::persona($this->a->id, 'Rosa', RolDeFabrica::Supervisor, $this->a->localId);
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('venta')->where('id', $this->a->ventaId)->update(['estado' => 'cobrada']));
    $this->turno = TurnoDePrueba::abrir($this->a, $this->caro);
    $this->token = Entrada::token('Caro');
});

function declaracion(array $montos): array
{
    $todas = [...array_fill_keys(['efectivo', 'tarjeta', 'yape', 'plin', 'transferencia', 'tarjeta_regalo'], 0), ...$montos];

    return array_map(fn (string $forma, int $monto) => ['forma_pago' => $forma, 'monto_cent' => $monto], array_keys($todas), $todas);
}

function cerrarTurno(array $montos = ['efectivo' => 20000], array $cambios = [], ?string $clave = null, ?string $turnoId = null): TestResponse
{
    return test()->withToken(test()->token)->postJson(
        'v1/turnos/'.($turnoId ?? test()->turno->id).'/cierre',
        ['declarado' => declaracion($montos), 'cola_pendiente' => 0, ...$cambios],
        ['Idempotency-Key' => $clave ?? (string) Str::uuid()],
    );
}

function accionesDeCaja(): array
{
    return Tenancy::ejecutarComo(test()->a->id, fn () => DB::table('auditoria')->where('objeto_tipo', 'turno_caja')->orderBy('id')->pluck('accion')->all());
}

it('cierra y responde la diferencia por forma de pago', function () {
    $this->turno->cobrar('efectivo', 11000);
    $this->turno->cobrar('efectivo', 1000, propina: true);
    $this->turno->cobrar('tarjeta', 2950);
    $this->turno->cobrar('efectivo', 99999, estado: 'anulada');
    $this->turno->cobrar('cortesia', 4000);
    $this->turno->mover('ingreso', 5000);
    $this->turno->mover('egreso', 4550);
    $this->turno->mover('apertura_cajon', 0);

    $respuesta = cerrarTurno(['efectivo' => 32150, 'tarjeta' => 3150])->assertOk()->assertJson([
        'estado' => 'cerrado', 'impedimentos' => [], 'declaracion' => 1,
        'esperado_cent' => 35400, 'declarado_cent' => 35300, 'diferencia_cent' => -100,
    ]);

    expect($respuesta->json('por_forma'))->toHaveCount(6)
        ->and($respuesta->json('por_forma.0'))->toBe(['forma_pago' => 'efectivo', 'esperado_cent' => 32450, 'declarado_cent' => 32150, 'diferencia_cent' => -300])
        ->and($respuesta->json('por_forma.1.diferencia_cent'))->toBe(200);

    $turno = $this->turno->guardado();
    expect([$turno->estado, $turno->cerrado_por, $turno->esperado_cent, $turno->declarado_cent, $turno->diferencia_cent, $turno->autorizacion_id])
        ->toBe(['cerrado', $this->caro, 35400, 35300, -100, null])
        ->and($turno->cerrado_en)->not->toBeNull()
        ->and($this->turno->declaraciones())->toBe([[1, 32150, 32450]])
        ->and(accionesDeCaja())->toBe(['turno.cerrar']);
});

it('no cierra con cuentas por cobrar y dice cuáles, sin mostrar lo esperado', function () {
    $mesa = $this->turno->venta(['mesa_id' => $this->a->mesaId, 'caja_id' => null, 'turno_id' => null, 'total_cent' => 8450]);
    $pedido = $this->turno->venta(['canal' => 'mostrador', 'numero_pedido' => 12, 'total_cent' => 2100, 'abierta_en' => '2026-12-30 18:30+00']);

    $respuesta = cerrarTurno(cambios: ['cola_pendiente' => 23])->assertConflict()->assertJson([
        'codigo' => 'ventas_por_cobrar',
        'ventas_por_cobrar' => [
            ['venta_id' => $mesa, 'mesa' => 'Mesa 1 (Salón)', 'numero_pedido' => null, 'total_cent' => 8450],
            ['venta_id' => $pedido, 'mesa' => null, 'numero_pedido' => 12, 'total_cent' => 2100],
        ],
        'cola_pendiente' => 23,
    ]);

    expect($respuesta->json('detalle'))->toContain('Mesa 1 (Salón)', 'pedido 12', '23 operaciones')
        ->and($respuesta->getContent())->not->toContain('esperado', 'diferencia')
        ->and($this->turno->declaraciones())->toBe([])
        ->and($this->turno->guardado()->estado)->toBe('abierto');
});

it('no espera las cuentas de otra caja', function () {
    $otra = Tenancy::ejecutarComo($this->a->id, function () {
        $cajaId = DB::table('caja')->insertGetId(['tenant_id' => $this->a->id, 'local_id' => $this->a->localId, 'nombre' => 'Caja 2']);
        $ambienteId = DB::table('ambiente')->insertGetId(['tenant_id' => $this->a->id, 'local_id' => $this->a->localId, 'nombre' => 'Terraza', 'caja_id' => $cajaId]);
        $mesaId = DB::table('mesa')->insertGetId(['tenant_id' => $this->a->id, 'ambiente_id' => $ambienteId, 'numero' => 1]);

        return (object) ['cajaId' => $cajaId, 'mesaId' => $mesaId];
    });
    $this->turno->venta(['mesa_id' => $otra->mesaId, 'turno_id' => null]);
    $this->turno->venta(['caja_id' => $otra->cajaId, 'turno_id' => null, 'canal' => 'mostrador']);

    cerrarTurno()->assertOk()->assertJsonPath('estado', 'cerrado');
});

it('no cierra con cola pendiente y dice cuántas operaciones', function () {
    cerrarTurno(cambios: ['cola_pendiente' => 1])->assertConflict()
        ->assertJson(['codigo' => 'cola_pendiente', 'cola_pendiente' => 1])->assertJsonMissingPath('ventas_por_cobrar');
    expect($this->turno->declaraciones())->toBe([]);
});

it('respeta el tope de faltante del rol', function (int $declarado, string $estado) {
    cerrarTurno(['efectivo' => $declarado])->assertOk()->assertJsonPath('estado', $estado);
    expect($this->turno->guardado()->estado)->toBe($estado);
})->with(['igual al tope' => [19500, 'cerrado'], 'un céntimo más' => [19499, 'abierto'], 'sobrante' => [90000, 'cerrado']]);

it('guarda la primera declaración aunque no cierre y exige autorizar la segunda', function () {
    cerrarTurno(['efectivo' => 18000])->assertOk()->assertJson([
        'estado' => 'abierto', 'impedimentos' => ['faltante_sin_autorizacion'], 'declaracion' => 1, 'diferencia_cent' => -2000,
    ]);
    expect($this->turno->declaraciones())->toBe([[1, 18000, 20000]]);

    $rechazo = cerrarTurno(['efectivo' => 20000])->assertConflict()->assertJsonPath('codigo', 'segunda_declaracion_sin_autorizacion');
    expect($rechazo->getContent())->not->toContain('esperado', 'diferencia_cent')
        ->and($this->turno->declaraciones())->toHaveCount(1);

    $autorizacion = $this->turno->autorizacion($this->rosa);
    cerrarTurno(['efectivo' => 18500], ['autorizacion_id' => $autorizacion])->assertOk()
        ->assertJson(['estado' => 'cerrado', 'declaracion' => 2, 'diferencia_cent' => -1500]);

    expect($this->turno->declaraciones())->toBe([[1, 18000, 20000], [2, 18500, 20000]])
        ->and($this->turno->guardado()->autorizacion_id)->toBe($autorizacion)
        ->and(accionesDeCaja())->toBe(['turno.declarar', 'turno.cerrar']);
});

it('cierra en la primera declaración si el faltante llega autorizado', function () {
    cerrarTurno(['efectivo' => 0], ['autorizacion_id' => $this->turno->autorizacion($this->rosa)])->assertOk()
        ->assertJson(['estado' => 'cerrado', 'declaracion' => 1, 'diferencia_cent' => -20000]);
});

it('no acepta una autorización que no corresponde', function (Closure $crear) {
    cerrarTurno(['efectivo' => 0], ['autorizacion_id' => $crear->call($this)])->assertUnprocessable()
        ->assertJsonPath('codigo', 'datos_invalidos')->assertJsonStructure(['campos' => ['autorizacion_id']]);
    expect($this->turno->declaraciones())->toBe([]);
})->with([
    'no existe' => [fn () => (string) Str::uuid()],
    'de otro permiso' => [fn () => $this->turno->autorizacion($this->rosa, ['capacidad' => 'cajon.abrir_sin_venta'])],
    'de otro turno' => [fn () => $this->turno->autorizacion($this->rosa, ['objeto_id' => (string) Str::uuid()])],
    'de otro tipo de registro' => [fn () => $this->turno->autorizacion($this->rosa, ['objeto_tipo' => 'venta'])],
    'dada por quien no tiene el permiso' => [fn () => $this->turno->autorizacion($this->caro)],
]);

it('repetir la misma operación no crea otra declaración', function () {
    $clave = (string) Str::uuid();
    $primera = cerrarTurno(['efectivo' => 18000], clave: $clave)->assertOk();
    $segunda = cerrarTurno(['efectivo' => 18000], clave: $clave)->assertOk();

    expect($segunda->json())->toBe($primera->json())->and($this->turno->declaraciones())->toHaveCount(1);
});

it('no vuelve a cerrar un turno cerrado', function () {
    cerrarTurno()->assertOk();
    cerrarTurno()->assertConflict()->assertJsonPath('codigo', 'turno_ya_cerrado');
});

it('rechaza una declaración incompleta o incorrecta', function (array $cambios, string $campo) {
    $respuesta = cerrarTurno(cambios: $cambios)->assertUnprocessable()->assertJsonPath('codigo', 'datos_invalidos');
    expect($respuesta->json('campos'))->toHaveKey($campo)->and($this->turno->declaraciones())->toBe([]);
})->with([
    'falta una forma' => [['declarado' => [['forma_pago' => 'efectivo', 'monto_cent' => 0]]], 'declarado'],
    'declara cortesía' => [['declarado' => declaracion(['cortesia' => 0])], 'declarado'],
    'forma repetida' => [['declarado' => [...declaracion([]), ['forma_pago' => 'yape', 'monto_cent' => 1]]], 'declarado.2.forma_pago'],
    'monto con decimales' => [['declarado' => [['forma_pago' => 'efectivo', 'monto_cent' => 10.5]]], 'declarado.0.monto_cent'],
    'monto negativo' => [['declarado' => [['forma_pago' => 'efectivo', 'monto_cent' => -1]]], 'declarado.0.monto_cent'],
    'sin cola' => [['cola_pendiente' => null], 'cola_pendiente'],
]);

it('exige permiso para cerrar en ese local', function () {
    Entrada::persona($this->a->id, 'Memo', RolDeFabrica::Mozo, $this->a->localId);
    $this->token = Entrada::token('Memo');
    cerrarTurno()->assertForbidden();
});

it('no encuentra turnos de otra empresa ni inexistentes', function () {
    $ajeno = TurnoDePrueba::abrir($this->b, Entrada::persona($this->b->id, 'Beto', RolDeFabrica::Cajero, $this->b->localId));
    cerrarTurno(turnoId: $ajeno->id)->assertNotFound();
    cerrarTurno(turnoId: (string) Str::uuid())->assertNotFound();
    cerrarTurno(turnoId: '7')->assertNotFound();
    expect($ajeno->guardado()->estado)->toBe('abierto');
});
