<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Tests\Acceso\Entrada;
use Tests\Permisos\Servidor\Equipo;

conDosEmpresas();

beforeEach(function () {
    $this->ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $this->luis = Entrada::persona($this->a->id, 'Luis', RolDeFabrica::Administrador);
    $this->rosa = Entrada::persona($this->a->id, 'Rosa', RolDeFabrica::Supervisor, $this->a->localId);
    $this->rolSupervisor = Tenancy::ejecutarComo($this->a->id, fn () => Equipo::rol(RolDeFabrica::Supervisor));
});

function ajustar(string $nombre, string $metodo, string $ruta, array $datos): TestResponse
{
    return test()->withToken(Entrada::token($nombre))->json($metodo, "v1/$ruta", $datos, ['Idempotency-Key' => (string) Str::uuid()]);
}

function filaDePersona(int $id): object
{
    return Tenancy::ejecutarComo(test()->a->id, fn () => DB::table('usuario')->where('id', $id)->sole());
}

function permisosDeRosa(): array
{
    $permisos = Tenancy::ejecutarComo(test()->a->id, fn () => app(AsignacionesGuardadas::class)->permisosDe(test()->rosa));

    return [$permisos->pidePin(test()->a->localId), $permisos->puedeAutorizarse(Capacidad::TurnoCerrarConFaltante, test()->a->localId)];
}

it('guarda solo el resumen del PIN, con una sal por persona', function () {
    ajustar('Ana', 'POST', "usuarios/$this->rosa/pin", ['pin' => '4826'])->assertNoContent();
    ajustar('Ana', 'POST', "usuarios/$this->luis/pin", ['pin' => '4826'])->assertNoContent();

    [$rosa, $luis] = [filaDePersona($this->rosa), filaDePersona($this->luis)];
    $esperado = base64_encode(hash_pbkdf2('sha256', '4826', (string) base64_decode($rosa->pin_sal, true), $rosa->pin_iteraciones, 32, true));
    expect($rosa->pin_hash)->toBe($esperado)->not->toBe($luis->pin_hash)
        ->and($rosa->pin_iteraciones)->toBeGreaterThanOrEqual(600000);

    $bitacora = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('auditoria')->where('accion', 'usuario.poner_pin')->get());
    expect($bitacora)->toHaveCount(2)->and($bitacora->toJson())->not->toContain('4826', $esperado);
});

it('dice si tiene PIN sin mostrarlo', function () {
    ajustar('Ana', 'GET', "usuarios/$this->rosa", [])->assertJsonPath('tiene_pin', false);
    ajustar('Ana', 'POST', "usuarios/$this->rosa/pin", ['pin' => '482615'])->assertNoContent();
    $respuesta = ajustar('Ana', 'GET', "usuarios/$this->rosa", [])->assertJsonPath('tiene_pin', true);
    expect($respuesta->getContent())->not->toContain('pin_hash', 'pin_sal');
});

it('rechaza un PIN que no tiene de 4 a 6 números', function (mixed $pin) {
    ajustar('Ana', 'POST', "usuarios/$this->rosa/pin", ['pin' => $pin])->assertUnprocessable()->assertJsonStructure(['campos' => ['pin']]);
    expect(filaDePersona($this->rosa)->pin_hash)->toBeNull();
})->with(['corto' => ['123'], 'largo' => ['1234567'], 'letras' => ['12a4'], 'número' => [4826], 'vacío' => [null]]);

it('solo cambia el PIN de otro quien tiene autoridad sobre esa persona', function () {
    ajustar('Luis', 'POST', "usuarios/$this->ana/pin", ['pin' => '4826'])->assertForbidden();
    ajustar('Rosa', 'POST', "usuarios/$this->luis/pin", ['pin' => '4826'])->assertForbidden();
    ajustar('Ana', 'POST', "usuarios/$this->ana/pin", ['pin' => '4826'])->assertNoContent();
    $ajena = Entrada::persona($this->b->id, 'Beto', RolDeFabrica::Dueno);
    ajustar('Ana', 'POST', "usuarios/$ajena/pin", ['pin' => '4826'])->assertNotFound();
});

it('el rol decide y la persona puede tener su propia excepción', function () {
    expect(permisosDeRosa())->toBe([true, true]);

    ajustar('Ana', 'PATCH', "roles/$this->rolSupervisor", ['pide_pin' => false, 'autoriza_lo_propio' => false])->assertOk()
        ->assertJson(['pide_pin' => false, 'autoriza_lo_propio' => false]);
    expect(permisosDeRosa())->toBe([false, false]);

    ajustar('Ana', 'PATCH', "usuarios/$this->rosa", ['pide_pin' => true, 'autoriza_lo_propio' => true])->assertOk()
        ->assertJson(['pide_pin' => true, 'autoriza_lo_propio' => true]);
    expect(permisosDeRosa())->toBe([true, true]);

    ajustar('Ana', 'PATCH', "usuarios/$this->rosa", ['pide_pin' => null, 'autoriza_lo_propio' => null])->assertOk()
        ->assertJson(['pide_pin' => null, 'autoriza_lo_propio' => null]);
    expect(permisosDeRosa())->toBe([false, false]);
});

it('deja en la bitácora el valor anterior y el nuevo', function () {
    ajustar('Ana', 'PATCH', "roles/$this->rolSupervisor", ['pide_pin' => false])->assertOk();
    ajustar('Ana', 'PATCH', "usuarios/$this->rosa", ['pide_pin' => true, 'puesto' => 'Jefa'])->assertOk();

    $detalles = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('auditoria')
        ->whereIn('accion', ['rol.cambiar_seguridad', 'usuario.cambiar_seguridad'])->orderBy('id')->pluck('detalle')
        ->map(fn (string $detalle) => json_decode($detalle, true))->all());
    expect($detalles)->toEqual([
        ['antes' => ['pide_pin' => true, 'autoriza_lo_propio' => true], 'despues' => ['pide_pin' => false, 'autoriza_lo_propio' => true]],
        ['antes' => ['pide_pin' => null, 'autoriza_lo_propio' => null], 'despues' => ['pide_pin' => true, 'autoriza_lo_propio' => null]],
    ]);
});

it('nadie cambia estos ajustes para sí mismo', function () {
    $rolDueno = Tenancy::ejecutarComo($this->a->id, fn () => Equipo::rol(RolDeFabrica::Dueno));
    ajustar('Luis', 'PATCH', "usuarios/$this->luis", ['pide_pin' => false])->assertConflict()->assertJsonPath('codigo', 'permisos_propios');
    ajustar('Ana', 'PATCH', "roles/$rolDueno", ['autoriza_lo_propio' => false])->assertConflict()->assertJsonPath('codigo', 'permisos_propios');
    ajustar('Luis', 'PATCH', "usuarios/$this->luis", ['telefono' => '999', 'pide_pin' => null])->assertOk();
});

it('la copia de un rol conserva sus ajustes', function () {
    ajustar('Ana', 'PATCH', "roles/$this->rolSupervisor", ['pide_pin' => false, 'autoriza_lo_propio' => true])->assertOk();
    ajustar('Ana', 'POST', 'roles', ['copiar_de' => $this->rolSupervisor, 'nombre' => 'Jefe de salón'])->assertCreated()
        ->assertJson(['pide_pin' => false, 'autoriza_lo_propio' => true]);
});
