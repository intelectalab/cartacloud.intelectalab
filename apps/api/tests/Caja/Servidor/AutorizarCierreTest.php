<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Permisos\PinGuardado;
use Tests\Acceso\Entrada;
use Tests\Caja\Servidor\TurnoDePrueba;

conDosEmpresas();

beforeEach(function () {
    $this->caro = Entrada::persona($this->a->id, 'Caro', RolDeFabrica::Cajero, $this->a->localId);
    $this->rosa = Entrada::persona($this->a->id, 'Rosa', RolDeFabrica::Supervisor, $this->a->localId);
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('venta')->where('id', $this->a->ventaId)->update(['estado' => 'cobrada']));
    $this->turno = TurnoDePrueba::abrir($this->a, $this->caro);
    $this->token = null;
});

function autorizarCierre(string $nombre, array $datos, ?string $clave = null, ?string $turnoId = null): TestResponse
{
    return test()->withToken(Entrada::token($nombre))->postJson(
        'v1/turnos/'.($turnoId ?? test()->turno->id).'/autorizaciones', $datos, ['Idempotency-Key' => $clave ?? (string) Str::uuid()],
    );
}

function autorizacionesGuardadas(): array
{
    return Tenancy::ejecutarComo(test()->a->id, fn () => DB::table('autorizacion')->get()->all());
}

it('registra quién la pidió, quién la dio, sobre qué y por qué vía', function () {
    $respuesta = autorizarCierre('Rosa', ['solicitado_por' => $this->caro, 'via' => 'pin_en_dispositivo', 'autorizado_por' => $this->caro])
        ->assertCreated()->assertJson([
            'capacidad' => 'turno.cerrar_con_faltante', 'solicitado_por' => $this->caro, 'autorizado_por' => $this->rosa, 'via' => 'dispositivo_propio',
        ]);

    $guardada = autorizacionesGuardadas()[0];
    expect([$guardada->id, $guardada->local_id, $guardada->capacidad, $guardada->solicitado_por, $guardada->autorizado_por, $guardada->via, $guardada->objeto_tipo, $guardada->objeto_id])
        ->toBe([$respuesta->json('id'), $this->a->localId, 'turno.cerrar_con_faltante', $this->caro, $this->rosa, 'dispositivo_propio', 'turno_caja', $this->turno->id])
        ->and($guardada->ocurrido_en)->not->toBeNull();

    $registro = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('auditoria')->where('accion', 'autorizacion.registrar')->sole());
    expect([$registro->objeto_tipo, $registro->objeto_id, $registro->usuario_id, $registro->local_id])
        ->toBe(['autorizacion', $respuesta->json('id'), $this->rosa, $this->a->localId]);
});

it('permite al cajero cerrar con faltante después de la aprobación', function () {
    $cerrar = fn (array $datos) => $this->withToken(Entrada::token('Caro'))->postJson("v1/turnos/{$this->turno->id}/cierre", [
        'declarado' => array_map(
            fn (string $forma) => ['forma_pago' => $forma, 'monto_cent' => 0],
            ['efectivo', 'tarjeta', 'yape', 'plin', 'transferencia', 'tarjeta_regalo'],
        ), 'cola_pendiente' => 0, ...$datos,
    ], ['Idempotency-Key' => (string) Str::uuid()]);

    $cerrar([])->assertOk()->assertJsonPath('estado', 'abierto');
    $id = autorizarCierre('Rosa', ['solicitado_por' => $this->caro])->json('id');
    $cerrar(['autorizacion_id' => $id])->assertOk()->assertJson(['estado' => 'cerrado', 'declaracion' => 2]);
});

it('quien tiene el permiso puede autorizarse a sí mismo', function () {
    autorizarCierre('Rosa', ['solicitado_por' => $this->rosa])->assertCreated()
        ->assertJson(['solicitado_por' => $this->rosa, 'autorizado_por' => $this->rosa]);
});

function ponerPin(int $personaId, string $pin = '4826'): void
{
    Tenancy::ejecutarComo(test()->a->id, fn () => DB::table('usuario')->where('id', $personaId)->update(PinGuardado::crear($pin)));
}

function autorizarConPin(array $cambios = [], string $nombre = 'Caro'): TestResponse
{
    return test()->withToken(test()->token ??= Entrada::token($nombre))->postJson('v1/turnos/'.test()->turno->id.'/autorizaciones/pin', [
        'id' => (string) Str::uuid(), 'usuario' => 'Rosa', 'pin' => '4826', ...$cambios,
    ]);
}

function sinAutorizarLoPropio(int $personaId): void
{
    Tenancy::ejecutarComo(test()->a->id, fn () => DB::table('usuario')->where('id', $personaId)->update(['autoriza_lo_propio' => false]));
}

it('el supervisor autoriza con su PIN en el equipo del cajero', function () {
    ponerPin($this->rosa);
    $id = (string) Str::uuid();
    autorizarConPin(['id' => $id])->assertCreated()->assertJson([
        'id' => $id, 'solicitado_por' => $this->caro, 'autorizado_por' => $this->rosa, 'via' => 'pin_en_dispositivo',
    ]);
    autorizarConPin(['id' => $id])->assertCreated()->assertJsonPath('id', $id);
    expect(autorizacionesGuardadas())->toHaveCount(1);
});

it('no revela si falló el usuario o el PIN y lo deja en la bitácora', function () {
    ponerPin($this->rosa);
    $sinUsuario = autorizarConPin(['usuario' => 'Nadie'])->assertUnprocessable();
    $sinPin = autorizarConPin(['pin' => '0000'])->assertUnprocessable()->assertJsonPath('codigo', 'pin_incorrecto');
    $nuncaTuvo = autorizarConPin(['usuario' => 'Caro'])->assertUnprocessable();

    expect($sinUsuario->json())->toBe($sinPin->json())->and($nuncaTuvo->json())->toBe($sinPin->json())
        ->and(autorizacionesGuardadas())->toBe([]);
    $fallos = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('auditoria')->where('accion', 'autorizacion.fallar_pin')->get());
    expect($fallos->pluck('detalle')->map(fn (string $detalle) => json_decode($detalle, true))->all())
        ->toBe([['usuario_id' => null], ['usuario_id' => $this->rosa], ['usuario_id' => $this->caro]]);
});

it('bloquea cinco minutos después de cinco fallos', function () {
    ponerPin($this->rosa);
    foreach (range(1, 5) as $intento) {
        autorizarConPin(['pin' => '0000', 'usuario' => $intento % 2 === 0 ? ' ROSA' : 'Rosa'])->assertUnprocessable();
    }
    autorizarConPin()->assertTooManyRequests()->assertHeader('Retry-After');
    $this->travel(6)->minutes();
    autorizarConPin()->assertCreated();
});

it('el PIN no reemplaza al permiso', function () {
    $memo = Entrada::persona($this->a->id, 'Memo', RolDeFabrica::Cajero, $this->a->localId);
    ponerPin($memo);
    autorizarConPin(['usuario' => 'Memo'])->assertForbidden();
    expect(autorizacionesGuardadas())->toBe([]);
});

it('pide PIN para autorizar aunque la persona entre sin PIN', function () {
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('usuario')->where('id', $this->rosa)->update(['pide_pin' => false]));
    autorizarConPin(['pin' => ''])->assertUnprocessable();
    autorizarConPin()->assertUnprocessable()->assertJsonPath('codigo', 'pin_incorrecto');
});

it('no autoriza lo propio quien tiene ese ajuste apagado', function () {
    ponerPin($this->rosa);
    sinAutorizarLoPropio($this->rosa);

    autorizarCierre('Rosa', ['solicitado_por' => $this->rosa])->assertConflict()->assertJsonPath('codigo', 'autorizacion_propia');
    autorizarConPin(nombre: 'Rosa')->assertConflict()->assertJsonPath('codigo', 'autorizacion_propia');
    expect(autorizacionesGuardadas())->toBe([]);
});

it('no se evita ese ajuste diciendo que la pidió otra persona', function () {
    sinAutorizarLoPropio($this->rosa);
    $id = autorizarCierre('Rosa', ['solicitado_por' => $this->caro])->assertCreated()->json('id');

    $this->withToken(Entrada::token('Rosa'))->postJson("v1/turnos/{$this->turno->id}/cierre", [
        'declarado' => [['forma_pago' => 'efectivo', 'monto_cent' => 0]], 'cola_pendiente' => 0, 'autorizacion_id' => $id,
    ], ['Idempotency-Key' => (string) Str::uuid()])->assertConflict()->assertJsonPath('codigo', 'autorizacion_propia');
    expect($this->turno->guardado()->estado)->toBe('abierto');
});

it('no la crea quien no tiene el permiso en ese local', function () {
    $otroLocal = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('local')->insertGetId([
        'tenant_id' => $this->a->id, 'nombre' => 'Sur', 'direccion' => 'Av. 2',
    ]));
    Entrada::persona($this->a->id, 'Raul', RolDeFabrica::Supervisor, $otroLocal);

    autorizarCierre('Caro', ['solicitado_por' => $this->caro])->assertForbidden();
    autorizarCierre('Raul', ['solicitado_por' => $this->caro])->assertForbidden();
    expect(autorizacionesGuardadas())->toBe([]);
});

it('rechaza a quien no puede haberla pedido', function (Closure $quien) {
    $respuesta = autorizarCierre('Rosa', ['solicitado_por' => $quien->call($this)])->assertUnprocessable()->assertJsonPath('codigo', 'datos_invalidos');
    expect($respuesta->json('campos'))->toHaveKey('solicitado_por')->and(autorizacionesGuardadas())->toBe([]);
})->with([
    'nadie' => [fn () => null],
    'texto' => [fn () => (string) $this->caro],
    'no puede cerrar turnos' => [fn () => Entrada::persona($this->a->id, 'Memo', RolDeFabrica::Mozo, $this->a->localId)],
    'de otra empresa' => [fn () => Entrada::persona($this->b->id, 'Beto', RolDeFabrica::Dueno)],
    'no existe' => [fn () => 999999999],
]);

it('repetir la misma operación no crea otra autorización', function () {
    $clave = (string) Str::uuid();
    $primera = autorizarCierre('Rosa', ['solicitado_por' => $this->caro], $clave)->assertCreated();
    $segunda = autorizarCierre('Rosa', ['solicitado_por' => $this->caro], $clave)->assertCreated();

    expect($segunda->json())->toBe($primera->json())->and(autorizacionesGuardadas())->toHaveCount(1);
});

it('no autoriza un turno cerrado', function () {
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('turno_caja')->where('id', $this->turno->id)->update(['estado' => 'cerrado']));
    autorizarCierre('Rosa', ['solicitado_por' => $this->caro])->assertConflict()->assertJsonPath('codigo', 'turno_ya_cerrado');
});

it('no encuentra turnos ajenos', function () {
    $ajeno = TurnoDePrueba::abrir($this->b, Entrada::persona($this->b->id, 'Beto', RolDeFabrica::Cajero, $this->b->localId));
    autorizarCierre('Rosa', ['solicitado_por' => $this->caro], turnoId: $ajeno->id)->assertNotFound();
});
