<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pos\Domain\Permisos\RolDeFabrica;
use Tests\Acceso\Entrada;
use Tests\Canales\Servidor\CanalesDePrueba;

conDosEmpresas();
beforeEach(function () {
    $this->ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $this->a = CanalesDePrueba::abrir($this->a);
    $this->b = CanalesDePrueba::abrir($this->b);
    $this->codigo = CanalesDePrueba::codigo($this->a, 'local');
});

function reservar(array $cambios = []): TestResponse
{
    return CanalesDePrueba::enviar('enlaces/'.test()->codigo.'/reservas', [
        'ambiente_id' => test()->a->ambienteId, 'fecha' => CanalesDePrueba::manana(), 'hora' => '20:00', 'personas' => 4,
        'nombre' => 'Rosa', 'telefono' => '999888777', ...$cambios,
    ]);
}

function atender(string $metodo, string $ruta, array $datos = []): TestResponse
{
    return test()->withToken(Entrada::token('Ana'))->json($metodo, "v1/$ruta", $datos, ['Idempotency-Key' => (string) Str::uuid()]);
}

function horasLibres(int $personas = 2): array
{
    return CanalesDePrueba::leer('enlaces/'.test()->codigo.'/horarios?fecha='.CanalesDePrueba::manana()."&personas=$personas")->assertOk()->json('ambientes.0.horas');
}

it('reserva por ambiente y hora, y quita esa franja', function () {
    expect(horasLibres())->toContain('12:00', '20:00', '22:00')->toHaveCount(21);
    $seguimiento = reservar()->assertCreated()->assertJson(['estado' => 'pendiente'])->json('seguimiento');

    expect(horasLibres())->toContain('18:00', '22:00')->not->toContain('18:30', '20:00', '21:30');
    reservar(['hora' => '21:00'])->assertConflict()->assertJson(['codigo' => 'sin_cupo']);
    $contenido = CanalesDePrueba::leer("reservas/$seguimiento")->assertOk()->assertJson(['ambiente' => 'Salón', 'personas' => 4, 'puede_cancelar' => true])->getContent();
    expect($contenido)->not->toContain('999888777')->not->toContain('Rosa');

    CanalesDePrueba::enviar("reservas/$seguimiento/cancelacion")->assertOk()->assertJson(['estado' => 'cancelada']);
    expect(horasLibres())->toContain('20:00');
});

it('rechaza la reserva', function (array $cambios, int $estado, string $codigo) {
    reservar($cambios)->assertStatus($estado)->assertJson(['codigo' => $codigo]);
})->with([
    'fuera del horario' => [['hora' => '10:00'], 409, 'fuera_de_horario'],
    'entre dos franjas' => [['hora' => '20:10'], 409, 'fuera_de_horario'],
    'en el pasado' => [['fecha' => '2020-01-01'], 409, 'fuera_de_horario'],
    'más personas que asientos' => [['personas' => 9], 409, 'sin_cupo'],
    'sin teléfono' => [['telefono' => null], 422, 'datos_invalidos'],
]);

it('no acepta el ambiente de otra empresa', function () {
    reservar(['ambiente_id' => $this->b->ambienteId])->assertConflict()->assertJson(['codigo' => 'sin_cupo']);
});

it('un evento ocupa todo el ambiente', function () {
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('reserva')->insert([
        'tenant_id' => $this->a->id, 'local_id' => $this->a->localId, 'ambiente_id' => $this->a->ambienteId, 'nombre' => 'Boda', 'personas' => 1,
        'inicio' => CanalesDePrueba::manana().' 12:00-05', 'fin' => CanalesDePrueba::manana().' 23:59-05', 'origen' => 'evento', 'estado' => 'confirmada',
    ]));
    expect(horasLibres(1))->toBe([]);
    $evento = atender('GET', "reservas?local_id={$this->a->localId}")->assertOk()->assertJsonPath('datos.0.puede_pasar_a', [])->json('datos.0.id');
    atender('POST', "reservas/$evento/estado", ['estado' => 'cancelada', 'motivo' => 'Prueba'])->assertConflict();
});

it('el local confirma y registra la llegada', function () {
    reservar()->assertCreated();
    $id = atender('GET', "reservas?local_id={$this->a->localId}&fecha=".CanalesDePrueba::manana())->assertOk()->assertJsonCount(1, 'datos')->json('datos.0.id');
    atender('POST', "reservas/$id/estado", ['estado' => 'llego'])->assertConflict()->assertJson(['codigo' => 'cambio_de_reserva_no_permitido']);
    atender('POST', "reservas/$id/estado", ['estado' => 'confirmada'])->assertOk();
    atender('POST', "reservas/$id/estado", ['estado' => 'cancelada'])->assertUnprocessable();
    atender('POST', "reservas/$id/estado", ['estado' => 'llego'])->assertOk()->assertJson(['puede_pasar_a' => []]);
    atender('POST', 'reservas', ['local_id' => $this->a->localId, 'ambiente_id' => $this->a->ambienteId, 'fecha' => CanalesDePrueba::manana(), 'hora' => '13:10', 'personas' => 2, 'nombre' => 'Luis'])
        ->assertCreated()->assertJson(['estado' => 'confirmada', 'origen' => 'manual']);
});

it('estima la espera solo con atenciones reales', function () {
    CanalesDePrueba::leer("enlaces/$this->codigo/fila?personas=3")->assertExactJson(['esperando' => 0, 'estimado_min' => null]);
    $dia = now()->subDays(3)->toDateString();
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('venta')->insert(array_map(fn (int $minutos): array => [
        'id' => (string) Str::uuid(), 'tenant_id' => $this->a->id, 'dia_operativo' => $dia, 'local_id' => $this->a->localId, 'mesa_id' => $this->a->mesaId,
        'dispositivo_id' => (string) Str::uuid(), 'canal' => 'salon', 'comensales' => 3, 'estado' => 'cobrada',
        'abierta_en' => "$dia 18:00+00", 'cobrada_en' => now()->parse("$dia 18:00+00")->addMinutes($minutos),
    ], [30, 40, 45, 50, 50, 50, 55, 60, 70, 900, 50])));

    CanalesDePrueba::leer("enlaces/$this->codigo/fila?personas=3")->assertExactJson(['esperando' => 0, 'estimado_min' => 50]);
    CanalesDePrueba::enviar("enlaces/$this->codigo/fila", ['nombre' => 'Rosa', 'personas' => 4])->assertCreated();
    $segundo = CanalesDePrueba::enviar("enlaces/$this->codigo/fila", ['nombre' => 'Luis', 'personas' => 3])->assertCreated()->json('seguimiento');
    CanalesDePrueba::leer("fila/$segundo")->assertOk()->assertJson(['posicion' => 2, 'estimado_min' => 100, 'avisado' => false]);
});

it('avisa, sienta y cuenta a quienes se fueron', function () {
    $entrar = fn (string $nombre) => CanalesDePrueba::enviar("enlaces/$this->codigo/fila", ['nombre' => $nombre, 'personas' => 2])->json('seguimiento');
    [$uno, $dos] = [$entrar('Rosa'), $entrar('Luis')];
    $entrar('Eva');
    $ids = atender('GET', "fila?local_id={$this->a->localId}")->assertOk()->assertJsonCount(3, 'datos')->json('datos.*.id');
    atender('POST', "fila/$ids[0]/aviso")->assertOk();
    CanalesDePrueba::leer("fila/$uno")->assertJson(['avisado' => true]);
    atender('POST', "fila/$ids[0]/resultado", ['resultado' => 'sentado'])->assertOk();
    atender('POST', "fila/$ids[0]/resultado", ['resultado' => 'se_fue'])->assertConflict()->assertJson(['codigo' => 'fila_resuelta']);
    CanalesDePrueba::enviar("fila/$dos/salida")->assertOk()->assertJson(['resultado' => 'cancelo', 'posicion' => null]);
    atender('POST', "fila/$ids[2]/resultado", ['resultado' => 'se_fue'])->assertOk();

    atender('GET', "reportes/fila?local_id={$this->a->localId}&desde=".now()->subDays(2)->toDateString().'&hasta='.now()->addDay()->toDateString())->assertOk()
        ->assertJson(['grupos' => 3, 'sentados' => 1, 'se_fueron' => 2, 'personas_que_se_fueron' => 4]);
});

it('filtra las reservas por fecha, estado y ambiente', function () {
    reservar()->assertCreated();
    $ver = fn (string $filtro): int => count(atender('GET', "reservas?local_id={$this->a->localId}&$filtro")->assertOk()->json('datos'));
    [$hoy, $manana, $pasado] = [now('America/Lima')->toDateString(), CanalesDePrueba::manana(), now('America/Lima')->addDays(2)->toDateString()];

    expect($ver("desde=$manana&hasta=$manana"))->toBe(1)->and($ver("desde=$pasado"))->toBe(0)->and($ver("hasta=$hoy"))->toBe(0)->and($ver("desde=$hoy"))->toBe(1)
        ->and($ver('estado=pendiente'))->toBe(1)->and($ver('estado=confirmada'))->toBe(0)
        ->and($ver("ambiente_id={$this->a->ambienteId}"))->toBe(1)->and($ver("ambiente_id={$this->b->ambienteId}"))->toBe(0);
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('reserva')->update(['fin' => DB::raw("inicio + interval '1 day'")]));
    expect($ver("desde=$pasado&hasta=$pasado"))->toBe(1);
    atender('GET', "reservas?local_id={$this->a->localId}&desde=$pasado&hasta=$hoy")->assertUnprocessable();
});

it('filtra el historial de la fila por fecha y estado', function () {
    foreach (['Rosa', 'Luis'] as $nombre) {
        CanalesDePrueba::enviar("enlaces/$this->codigo/fila", ['nombre' => $nombre, 'personas' => 2])->assertCreated();
    }
    $ver = fn (string $filtro): array => atender('GET', "fila?local_id={$this->a->localId}$filtro")->assertOk()->json('datos.*.nombre');
    $primero = atender('GET', "fila?local_id={$this->a->localId}")->json('datos.0.id');
    atender('POST', "fila/$primero/resultado", ['resultado' => 'se_fue'])->assertOk();
    [$antes, $manana] = [now()->subDays(2)->toDateString(), now()->addDay()->toDateString()];

    expect($ver(''))->toBe(['Luis'])->and($ver('&estado=esperando'))->toBe(['Luis'])->and($ver('&estado=se_fue'))->toBe(['Rosa'])->and($ver('&estado=sentado'))->toBe([])
        ->and($ver("&desde=$antes&hasta=$manana"))->toHaveCount(2)->and($ver("&desde=$antes&hasta=$manana&estado=esperando"))->toBe(['Luis'])
        ->and($ver('&desde=2020-01-01&hasta=2020-01-31'))->toBe([]);
});
