<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pos\Domain\Permisos\RolDeFabrica;
use Tests\Acceso\Entrada;
use Tests\Dispositivos\EquipoDePrueba;

conDosEmpresas();

beforeEach(function () {
    $this->ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $this->beto = Entrada::persona($this->b->id, 'Beto', RolDeFabrica::Dueno);
    $this->mozo = Entrada::persona($this->a->id, 'Memo', RolDeFabrica::Mozo, $this->a->localId);
});

function seriesDeA(string $estado = 'activa'): array
{
    return Tenancy::ejecutarComo(test()->a->id, fn () => DB::table('serie_comprobante')->where('estado', $estado)->orderBy('serie')->pluck('serie')->all());
}

function verEquipo(): array
{
    return EquipoDePrueba::enElPanel('Ana', 'equipos/'.test()->a->cajaId, metodo: 'GET')->assertOk()->json();
}

function forzar(string $motivo = 'Se perdió la tableta'): array
{
    return EquipoDePrueba::enElPanel('Ana', 'cajas/'.test()->a->cajaId.'/traspaso-forzado', ['motivo' => $motivo])->assertOk()->json();
}

function liberar(EquipoDePrueba $equipo, array $series, int $cola = 0, ?int $persona = null): TestResponse
{
    return test()->withToken($equipo->token)->postJson("v1/cajas/{$equipo->empresa->cajaId}/liberar", ['cola_pendiente' => $cola, 'series' => $series],
        ['Idempotency-Key' => (string) Str::uuid(), 'X-Usuario-Id' => (string) ($persona ?? $equipo->personaId)]);
}

it('registra el equipo con un código que sirve una sola vez', function () {
    $codigo = EquipoDePrueba::enlace($this->a, 'Ana');
    EquipoDePrueba::usarCodigo(strtolower($codigo))->assertCreated()
        ->assertJson(['modo' => 'caja', 'caja_id' => $this->a->cajaId, 'local_id' => $this->a->localId]);
    EquipoDePrueba::usarCodigo($codigo)->assertStatus(410)->assertJson(['codigo' => 'codigo_vencido']);

    expect(seriesDeA())->toBe(['B001', 'BC01', 'F001', 'FC01'])
        ->and(verEquipo())->toMatchArray(['codigo_vence_en' => null, 'anteriores' => [], 'series_congeladas' => []])
        ->and(verEquipo()['equipo']['nombre'])->toBe('Caja principal');
});

it('rechaza un código anterior, vencido, inventado o de otra empresa', function () {
    $anterior = EquipoDePrueba::enlace($this->a, 'Ana');
    $vigente = EquipoDePrueba::enlace($this->a, 'Ana');
    $deOtra = preg_replace('/^\d+/', (string) $this->b->id, $vigente);
    foreach ([$anterior, $deOtra, 'nada', '1-AAAA-AAAA', "{$this->a->id}-AAAA-AAAA"] as $codigo) {
        EquipoDePrueba::usarCodigo($codigo)->assertStatus(410);
    }
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('codigo_enlace')->whereNull('anulado_en')->update(['vence_en' => now()->subMinute()]));
    EquipoDePrueba::usarCodigo($vigente)->assertStatus(410);
    expect(seriesDeA())->toBe([]);
});

it('limita los intentos de adivinar un código', function () {
    foreach (range(1, 10) as $intento) {
        EquipoDePrueba::usarCodigo("{$this->a->id}-AAAA-AAAA")->assertStatus(410);
    }
    EquipoDePrueba::usarCodigo(EquipoDePrueba::enlace($this->a, 'Ana'))->assertTooManyRequests();
});

it('no guarda el código ni el token en claro', function () {
    $codigo = EquipoDePrueba::enlace($this->a, 'Ana');
    $token = EquipoDePrueba::usarCodigo($codigo)->json('token');
    $guardado = Tenancy::ejecutarComo($this->a->id, fn () => json_encode([
        DB::table('codigo_enlace')->get(), DB::table('dispositivo')->get(), DB::table('auditoria')->get(), DB::table('operacion_en_linea')->get(),
    ]));
    expect($guardado)->not->toContain($token)->not->toContain($codigo)->not->toContain(substr($codigo, -9));
});

it('una caja tiene un solo equipo', function () {
    EquipoDePrueba::registrar($this->a, 'Ana', $this->ana);
    EquipoDePrueba::enElPanel('Ana', "cajas/{$this->a->cajaId}/enlace")->assertConflict()->assertJson(['codigo' => 'caja_con_equipo']);
});

it('cada caja recibe series que no usa ninguna otra', function () {
    EquipoDePrueba::registrar($this->a, 'Ana', $this->ana);
    $otraCaja = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('caja')->insertGetId(['tenant_id' => $this->a->id, 'local_id' => $this->a->localId, 'nombre' => 'Caja 2']));
    EquipoDePrueba::registrar($this->a->con(cajaId: $otraCaja), 'Ana', $this->ana);
    EquipoDePrueba::registrar($this->b, 'Beto', $this->beto);
    expect(seriesDeA())->toBe(['B001', 'B002', 'BC01', 'BC02', 'F001', 'F002', 'FC01', 'FC02']);
});

it('un equipo perdido deja sus series congeladas y el siguiente recibe otras', function () {
    $perdido = EquipoDePrueba::registrar($this->a, 'Ana', $this->ana);
    $perdido->descargar()->assertOk();
    expect(forzar())->toEqual(['series_congeladas' => ['B001', 'BC01', 'F001', 'FC01'], 'series_nuevas' => ['B002', 'BC02', 'F002', 'FC02']]);
    $perdido->descargar()->assertForbidden()->assertJson(['codigo' => 'dispositivo_revocado']);

    $nuevo = EquipoDePrueba::registrar($this->a, 'Ana', $this->ana);
    expect(array_column($nuevo->descargar()->json('entidades.serie_comprobante'), 'serie'))->toBe(['B002', 'BC02', 'F002', 'FC02'])
        ->and(seriesDeA('congelada'))->toBe(['B001', 'BC01', 'F001', 'FC01'])
        ->and(array_column(verEquipo()['series_congeladas'], 'serie'))->toBe(['B001', 'BC01', 'F001', 'FC01'])
        ->and(verEquipo()['anteriores'])->toHaveCount(1);
    $traspaso = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('traspaso_caja')->sole());
    expect([$traspaso->clase, $traspaso->dispositivo_saliente, $traspaso->dispositivo_entrante])->toBe(['forzado', $perdido->id, $nuevo->id]);
});

it('un equipo que nunca se conectó no gasta series', function () {
    EquipoDePrueba::registrar($this->a, 'Ana', $this->ana);
    expect(forzar())->toEqual(['series_congeladas' => [], 'series_nuevas' => []])
        ->and(seriesDeA())->toBe(['B001', 'BC01', 'F001', 'FC01']);
});

it('revocar pide un motivo y un equipo que revocar', function () {
    $ruta = "cajas/{$this->a->cajaId}/traspaso-forzado";
    EquipoDePrueba::enElPanel('Ana', $ruta, ['motivo' => 'corto'])->assertUnprocessable();
    EquipoDePrueba::enElPanel('Ana', $ruta, ['motivo' => 'Se perdió la tableta'])->assertConflict()->assertJson(['codigo' => 'caja_sin_equipo']);
});

/** @return list<array{serie: string, ultimo_correlativo: int}> */
function numeros(int $deFactura): array
{
    return array_map(fn (string $serie): array => ['serie' => $serie, 'ultimo_correlativo' => $serie === 'F001' ? $deFactura : 0], ['F001', 'B001', 'FC01', 'BC01']);
}

it('una entrega ordenada conserva las series', function () {
    $equipo = EquipoDePrueba::registrar($this->a, 'Ana', $this->ana);
    $series = numeros(0);
    liberar($equipo, $series, cola: 1)->assertConflict()->assertJson(['codigo' => 'cola_pendiente']);
    liberar($equipo, numeros(3))->assertConflict();
    liberar($equipo, $series, persona: $this->mozo)->assertForbidden();
    liberar($equipo, $series)->assertNoContent();
    liberar($equipo, $series)->assertForbidden();

    EquipoDePrueba::registrar($this->a, 'Ana', $this->ana);
    expect(seriesDeA())->toBe(['B001', 'BC01', 'F001', 'FC01'])->and(seriesDeA('congelada'))->toBe([]);
});

it('no se entrega una caja con el turno abierto', function () {
    $equipo = EquipoDePrueba::registrar($this->a, 'Ana', $this->ana);
    $equipo->abrirTurno();
    liberar($equipo, numeros(0))
        ->assertConflict()->assertJson(['codigo' => 'turno_abierto']);
});

it('la persona del equipo debe trabajar en el local', function (mixed $persona, string $codigo) {
    $equipo = EquipoDePrueba::registrar($this->a, 'Ana', $this->ana);
    $id = $persona instanceof Closure ? $persona->call($this) : $persona;
    test()->withToken($equipo->token)->postJson("v1/cajas/{$this->a->cajaId}/liberar", [], ['X-Usuario-Id' => (string) $id])
        ->assertForbidden()->assertJson(['codigo' => $codigo]);
})->with([
    'sin persona' => ['', 'persona_no_valida'],
    'de otra empresa' => [fn () => $this->beto, 'persona_no_valida'],
    'inventada' => ['999999999', 'persona_no_valida'],
]);

it('el equipo cierra solo los turnos de su caja y queda anotado quién y desde dónde', function () {
    $equipo = EquipoDePrueba::registrar($this->a, 'Ana', $this->ana);
    $turno = $equipo->abrirTurno();
    $cabeceras = fn (int $quien) => ['Idempotency-Key' => (string) Str::uuid(), 'X-Usuario-Id' => (string) $quien];
    $declarado = array_map(fn (string $forma) => ['forma_pago' => $forma, 'monto_cent' => $forma === 'efectivo' ? 10000 : 0],
        ['efectivo', 'tarjeta', 'yape', 'plin', 'transferencia', 'tarjeta_regalo']);
    test()->withToken($equipo->token)->postJson('v1/turnos/'.Str::uuid().'/cierre', [], $cabeceras($this->ana))->assertNotFound();
    test()->withToken($equipo->token)->postJson("v1/turnos/$turno/cierre", [], $cabeceras($this->mozo))->assertForbidden();
    $cierre = fn () => test()->withToken($equipo->token)->postJson("v1/turnos/$turno/cierre", ['declarado' => $declarado, 'cola_pendiente' => 0], $cabeceras($this->ana));
    $cierre()->assertConflict()->assertJson(['codigo' => 'ventas_por_cobrar']);
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('venta')->where('id', $this->a->ventaId)->update(['estado' => 'cobrada']));
    $cierre()->assertOk()->assertJson(['estado' => 'cerrado']);

    $anotado = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('auditoria')->where('accion', 'turno.cerrar')->sole());
    expect([$anotado->usuario_id, $anotado->dispositivo_id])->toBe([$this->ana, $equipo->id]);
});

it('solo quien puede registrar equipos los ve y los cambia', function () {
    foreach (['equipos' => 'GET', "equipos/{$this->a->cajaId}" => 'GET', "cajas/{$this->a->cajaId}/enlace" => 'POST', "cajas/{$this->a->cajaId}/traspaso-forzado" => 'POST'] as $ruta => $metodo) {
        EquipoDePrueba::enElPanel('Memo', $ruta, metodo: $metodo)->assertForbidden();
    }
});

it('ninguna empresa toca los equipos de otra', function () {
    $equipo = EquipoDePrueba::registrar($this->a, 'Ana', $this->ana);
    foreach (["equipos/{$this->a->cajaId}" => 'GET', "cajas/{$this->a->cajaId}/enlace" => 'POST', "cajas/{$this->a->cajaId}/traspaso-forzado" => 'POST'] as $ruta => $metodo) {
        EquipoDePrueba::enElPanel('Beto', $ruta, ['motivo' => 'Se perdió la tableta'], $metodo)->assertNotFound();
    }
    expect(json_encode(EquipoDePrueba::enElPanel('Beto', 'equipos', metodo: 'GET')->json()))->not->toContain('Caja principal');

    $falso = preg_replace('/^pos_\d+/', "pos_{$this->b->id}", $equipo->token);
    test()->withToken($falso)->getJson('v1/sync/descarga')->assertUnauthorized();
    test()->withToken($equipo->token.'0')->getJson('v1/sync/descarga')->assertUnauthorized();
    test()->withToken($equipo->token)->getJson('v1/equipos')->assertUnauthorized();
});
