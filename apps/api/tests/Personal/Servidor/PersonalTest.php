<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pos\Domain\Permisos\RolDeFabrica;
use Tests\Acceso\Entrada;
use Tests\Personal\Servidor\PersonalDePrueba;
use Tests\Reportes\Cuenta;

conDosEmpresas();

beforeEach(function () {
    $this->otro = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('local')->insertGetId(['tenant_id' => $this->a->id, 'nombre' => 'Sur', 'direccion' => 'Av. 2']));
    $this->ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Administrador);
    $this->sara = Entrada::persona($this->a->id, 'Sara', RolDeFabrica::Administrador, $this->a->localId);
    $this->leo = Entrada::persona($this->a->id, 'Leo', RolDeFabrica::Mozo, $this->a->localId);
    $this->sol = Entrada::persona($this->a->id, 'Sol', RolDeFabrica::Mozo, $this->otro);
    $this->supervisor = Entrada::persona($this->a->id, 'Super', RolDeFabrica::Supervisor, $this->a->localId);
    $this->turno = ['local_id' => $this->a->localId, 'usuario_id' => $this->leo, 'fecha' => '2026-12-14', 'inicio' => '18:00', 'fin' => '02:00'];
});

function personal(string $metodo, string $ruta, array $datos = [], string $quien = 'Ana'): TestResponse
{
    return test()->withToken(Entrada::token($quien))->json($metodo, "v1/$ruta", $datos, ['Idempotency-Key' => (string) Str::uuid()]);
}

function bitacoraDe(string $accion): array
{
    return Tenancy::ejecutarComo(test()->a->id, fn () => DB::table('auditoria')->where('accion', $accion)->orderBy('id')
        ->pluck('detalle')->map(fn (?string $detalle) => json_decode((string) $detalle, true))->all());
}

it('muestra el costo por hora solo a quien programa en ese local', function () {
    $local = "personal?local_id={$this->a->localId}";
    PersonalDePrueba::costo($this->a, $this->leo, 1200, '2026-12-01 00:00+00');

    expect(personal('GET', $local, [], 'Sara')->assertOk()->json('datos.*.nombre'))->toBe(['Leo', 'Sara', 'Super'])
        ->and(personal('GET', $local)->json('datos.*.nombre'))->toBe(['Ana', 'Leo', 'Sara', 'Super'])
        ->and(personal('GET', $local)->json('datos.1'))->toBe(['id' => $this->leo, 'nombre' => 'Leo', 'puesto' => null, 'costo_hora_cent' => 1200, 'locales' => [$this->a->localId], 'toda_la_empresa' => false]);
    personal('GET', "personal?local_id=$this->otro", [], 'Sara')->assertForbidden();
    personal('GET', 'personal', [], 'Sara')->assertForbidden();
    personal('GET', $local, [], 'Leo')->assertForbidden();
    personal('GET', $local, [], 'Super')->assertForbidden();
    personal('GET', "personal?local_id={$this->b->localId}")->assertUnprocessable();
});

it('guarda el costo por hora con su historia', function () {
    $datos = ['local_id' => $this->a->localId, 'costo_hora_cent' => 1200];
    personal('PATCH', "personal/$this->leo", $datos, 'Sara')->assertNoContent();
    personal('PATCH', "personal/$this->leo", $datos, 'Sara')->assertNoContent();
    personal('PATCH', "personal/$this->leo", ['costo_hora_cent' => 1500])->assertNoContent();

    expect(bitacoraDe('personal.poner_costo'))->toHaveCount(2)->and(json_encode(bitacoraDe('personal.poner_costo')))->not->toContain('1200')
        ->and(Tenancy::ejecutarComo($this->a->id, fn () => DB::table('costo_hora')->orderBy('id')->pluck('costo_hora_cent')->all()))->toBe([1200, 1500]);
});

it('no deja cambiar el costo de quien trabaja donde no programas', function () {
    $datos = ['local_id' => $this->a->localId, 'costo_hora_cent' => 1200];
    personal('PATCH', "personal/$this->sol", $datos, 'Sara')->assertForbidden();
    personal('PATCH', "personal/$this->ana", $datos, 'Sara')->assertForbidden();
    personal('PATCH', "personal/$this->leo", ['costo_hora_cent' => -1])->assertUnprocessable();
    personal('PATCH', 'personal/999999999', $datos)->assertNotFound();
});

it('programa un turno con el costo copiado', function () {
    personal('POST', 'turnos-personal', $this->turno, 'Sara')->assertConflict()->assertJson(['codigo' => 'sin_costo_por_hora']);
    PersonalDePrueba::costo($this->a, $this->leo, 1250, '2026-12-01 00:00+00');
    $id = personal('POST', 'turnos-personal', $this->turno, 'Sara')->assertCreated()
        ->assertJson(['inicio' => '18:00', 'fin' => '02:00', 'segundos' => 28800, 'costo_hora_cent' => 1250, 'costo_cent' => 10000])->json('id');
    PersonalDePrueba::costo($this->a, $this->leo, 9900, '2026-12-02 00:00+00');

    expect(personal('PATCH', "turnos-personal/$id", ['fin' => '22:00'], 'Sara')->assertOk()->json('costo_cent'))->toBe(5000)
        ->and(personal('GET', 'turnos-personal?desde=2026-12-14&hasta=2026-12-20')->json('datos.*.id'))->toBe([$id])
        ->and(personal('GET', 'turnos-personal?desde=2026-12-15&hasta=2026-12-20')->json('datos'))->toBe([])
        ->and(bitacoraDe('turno_personal.cambiar'))->toEqual([['antes' => ['fin' => '02:00:00'], 'despues' => ['fin' => '22:00']]]);
});

it('no cruza los turnos de una persona', function (array $cambio, int $estado) {
    PersonalDePrueba::costo($this->a, $this->leo, 1000, '2026-12-01 00:00+00');
    personal('POST', 'turnos-personal', $this->turno)->assertCreated();
    personal('POST', 'turnos-personal', [...$this->turno, ...$cambio])->assertStatus($estado);
})->with([
    'mismo horario' => [[], 409],
    'madrugada siguiente' => [['fecha' => '2026-12-15', 'inicio' => '01:00', 'fin' => '06:00'], 409],
    'justo al terminar' => [['fecha' => '2026-12-15', 'inicio' => '02:00', 'fin' => '06:00'], 201],
    'antes de empezar' => [['inicio' => '10:00', 'fin' => '18:00'], 201],
    'sin duración' => [['fecha' => '2026-12-16', 'fin' => '18:00'], 422],
]);

it('anula un turno con motivo y libera su horario', function () {
    PersonalDePrueba::costo($this->a, $this->leo, 1000, '2026-12-01 00:00+00');
    $id = personal('POST', 'turnos-personal', $this->turno)->json('id');
    personal('POST', "turnos-personal/$id/anulacion", [])->assertUnprocessable();
    personal('POST', "turnos-personal/$id/anulacion", ['motivo' => 'Descanso'], 'Super')->assertForbidden();
    personal('POST', "turnos-personal/$id/anulacion", ['motivo' => 'Descanso'])->assertNoContent();
    personal('POST', "turnos-personal/$id/anulacion", ['motivo' => 'Descanso'])->assertNotFound();
    personal('PATCH', "turnos-personal/$id", ['fin' => '23:00'])->assertNotFound();
    personal('POST', 'turnos-personal', $this->turno)->assertCreated();
});

it('no programa a quien no trabaja en el local', function () {
    PersonalDePrueba::costo($this->a, $this->sol, 1000, '2026-12-01 00:00+00');
    personal('POST', 'turnos-personal', [...$this->turno, 'usuario_id' => $this->sol])->assertUnprocessable()->assertJsonStructure(['campos' => ['usuario_id']]);
    personal('POST', 'turnos-personal', [...$this->turno, 'local_id' => $this->otro], 'Sara')->assertForbidden();
});

it('señala las marcas sin pareja y las corrige con motivo', function () {
    PersonalDePrueba::jornada($this->a, $this->leo, '2026-12-14 18:00', '2026-12-15 02:00');
    $sola = PersonalDePrueba::marca($this->a, $this->leo, 'entrada', '2026-12-15 18:00');
    PersonalDePrueba::marca($this->a, $this->sol, 'entrada', '2026-12-15 18:00', $this->otro);
    $ruta = "marcaciones?local_id={$this->a->localId}&desde=2026-12-14&hasta=2026-12-15";

    expect(personal('GET', $ruta, [], 'Sara')->json('datos.*.sin_pareja'))->toBe([true, false, false])
        ->and(personal('GET', "$ruta&estado=sin_pareja")->json('datos.*.id'))->toBe([$sola])
        ->and(personal('GET', 'marcaciones?desde=2026-12-14&hasta=2026-12-14')->json('datos.*.tipo'))->toBe(['salida', 'entrada']);

    $salida = ['local_id' => $this->a->localId, 'usuario_id' => $this->leo, 'tipo' => 'salida', 'ocurrido_en' => '2026-12-16T01:00:00-05:00', 'motivo' => 'Olvidó marcar'];
    personal('POST', 'marcaciones', [...$salida, 'motivo' => ''], 'Sara')->assertUnprocessable();
    personal('POST', 'marcaciones', [...$salida, 'ocurrido_en' => '2099-01-01T00:00:00-05:00'], 'Sara')->assertUnprocessable();
    personal('POST', 'marcaciones', [...$salida, 'usuario_id' => $this->sol], 'Sara')->assertUnprocessable();
    personal('POST', 'marcaciones', $salida, 'Super')->assertForbidden();
    personal('POST', 'marcaciones', $salida, 'Sara')->assertCreated();
    $nueva = personal('POST', "marcaciones/$sola/correccion", ['ocurrido_en' => '2026-12-15T17:00:00-05:00', 'motivo' => 'Entró antes'], 'Sara')->assertCreated()->json('id');

    expect(personal('GET', $ruta)->json('datos.*.sin_pareja'))->toBe([false, false, false, false])
        ->and(personal('GET', $ruta)->json('datos.0.corrigio'))->toBe('Sara')
        ->and(Tenancy::ejecutarComo($this->a->id, fn () => DB::table('marcacion')->where('id', $sola)->value('anulada_motivo')))->toBe('Entró antes')
        ->and(Tenancy::ejecutarComo($this->a->id, fn () => DB::table('marcacion')->where('id', $nueva)->value('corrige_id')))->toBe($sola)
        ->and(bitacoraDe('marcacion.corregir'))->toHaveCount(1);
    personal('POST', "marcaciones/$nueva/anulacion", ['motivo' => 'Repetida'])->assertNoContent();
    personal('POST', "marcaciones/$sola/anulacion", ['motivo' => 'Repetida'])->assertNotFound();
    personal('POST', 'marcaciones/otra/anulacion', ['motivo' => 'Repetida'])->assertNotFound();
});

it('compara lo trabajado con lo programado', function () {
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('local')->where('id', $this->a->localId)->update(['meta_laboral_bp' => 2000]));
    PersonalDePrueba::costo($this->a, $this->leo, 1000, '2026-12-01 00:00+00');
    personal('POST', 'turnos-personal', $this->turno)->assertCreated();
    PersonalDePrueba::jornada($this->a, $this->leo, '2026-12-14 18:00', '2026-12-15 01:00');
    PersonalDePrueba::costo($this->a, $this->leo, 2000, '2026-12-15 12:00+00');
    PersonalDePrueba::jornada($this->a, $this->leo, '2026-12-15 18:00', '2026-12-15 19:00');
    PersonalDePrueba::jornada($this->a, $this->sara, '2026-12-15 18:00', '2026-12-15 19:00');
    PersonalDePrueba::jornada($this->a, $this->sol, '2026-12-15 18:00', '2026-12-15 20:00', $this->otro);
    Tenancy::ejecutarComo($this->a->id, function () {
        $vender = fn (int $localId, int $netoCent) => tap(Cuenta::cobrada($localId, '2026-12-14', '2026-12-14 20:00+00'), fn (Cuenta $cuenta) => $cuenta->con(null, 'Menú', 1, $netoCent, 0));
        $devuelta = $vender($this->a->localId, 37000);
        $boleta = $devuelta->comprobante('03', '2026-12-14 20:00+00', 37000, 0);
        $devuelta->comprobante('07', '2026-12-15 20:00+00', 1000, 0, $boleta);
        $vender($this->a->localId, 99900)->anular('2026-12-14 21:00+00');
        $vender($this->otro, 4000);
    });
    $rango = 'desde=2026-12-14&hasta=2026-12-20';
    $informe = personal('GET', "reportes/costo-laboral?local_id={$this->a->localId}&$rango", [], 'Sara')->assertOk();

    expect($informe->json('programado'))->toBe(['segundos' => 28800, 'costo_cent' => 8000, 'porcentaje_bp' => 2222, 'exceso_cent' => 800])
        ->and($informe->json('real'))->toBe(['segundos' => 32400, 'costo_cent' => 9000, 'porcentaje_bp' => 2500, 'exceso_cent' => 1800])
        ->and($informe->json('meta_laboral_bp'))->toBe(2000)
        ->and($informe->json('personas.*.nombre'))->toBe(['Leo', 'Sara'])
        ->and($informe->json('personas.*.sin_costo'))->toBe([false, true])
        ->and($informe->json('personas.0'))->toMatchArray(['programado_seg' => 28800, 'trabajado_seg' => 28800, 'diferencia_seg' => 0, 'costo_programado_cent' => 8000, 'costo_real_cent' => 9000]);

    $red = personal('GET', "reportes/costo-laboral?$rango");
    expect($red->json('venta_neta_cent'))->toBe(40000)->and($red->json('meta_laboral_bp'))->toBeNull()
        ->and($red->json('personas.*.local'))->toBe(['Centro', 'Centro', 'Sur']);
    personal('GET', "reportes/costo-laboral?$rango", [], 'Sara')->assertForbidden();
    personal('GET', "reportes/costo-laboral?local_id={$this->a->localId}&$rango", [], 'Super')->assertForbidden();
    personal('GET', 'reportes/costo-laboral?desde=2026-12-20&hasta=2026-12-14')->assertUnprocessable();
    personal('GET', 'reportes/costo-laboral?desde=2025-01-01&hasta=2026-12-14')->assertUnprocessable();
});

it('lista turnos y marcas solo de los locales donde programas', function (string $ruta) {
    $rango = 'desde=2026-12-14&hasta=2026-12-20';
    personal('GET', "$ruta?local_id={$this->a->localId}&$rango", [], 'Sara')->assertOk();
    personal('GET', "$ruta?local_id=$this->otro&$rango", [], 'Sara')->assertForbidden();
    personal('GET', "$ruta?$rango", [], 'Sara')->assertForbidden();
    personal('GET', "$ruta?local_id={$this->a->localId}&$rango", [], 'Leo')->assertForbidden();
})->with(['turnos-personal', 'marcaciones']);

it('no toca turnos ni marcas de un local donde no programas', function () {
    PersonalDePrueba::costo($this->a, $this->sol, 1200, '2026-12-01 00:00+00');
    $turno = personal('POST', 'turnos-personal', [...$this->turno, 'local_id' => $this->otro, 'usuario_id' => $this->sol])->assertCreated()->json('id');
    $marca = PersonalDePrueba::marca($this->a, $this->sol, 'entrada', '2026-12-15 18:00', $this->otro);

    personal('PATCH', "turnos-personal/$turno", ['fin' => '22:00'], 'Sara')->assertForbidden();
    personal('POST', "turnos-personal/$turno/anulacion", ['motivo' => 'Descanso'], 'Sara')->assertForbidden();
    personal('POST', "marcaciones/$marca/correccion", ['ocurrido_en' => '2026-12-15T17:00:00-05:00', 'motivo' => 'Entró antes'], 'Sara')->assertForbidden();
    personal('POST', "marcaciones/$marca/anulacion", ['motivo' => 'Repetida'], 'Sara')->assertForbidden();
});
