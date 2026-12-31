<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\IA\ClaveGuardada;
use Pos\Infrastructure\IA\MotivoDeFallo;
use Tests\IA\Servidor\Ia;
use Tests\Interno\Equipo;

conDosEmpresas();
beforeEach(fn () => Equipo::preparar());

it('prueba la clave, la guarda y nunca la devuelve', function () {
    Ia::falsa()->contesta('{"listo":true}');
    Equipo::pide('GET', 'ia')->assertOk()->assertJson(['clave_guardada_en' => null, 'clave_sirve' => false]);
    $respuesta = Equipo::pide('POST', 'ia/clave', ['clave' => Ia::CLAVE])->assertNoContent();

    $vista = Equipo::pide('GET', 'ia')->assertOk()->assertJson(['clave_sirve' => true]);
    expect($vista->json('clave_guardada_en'))->toEndWith('Z')
        ->and($respuesta->getContent().$vista->getContent())->not->toContain(Ia::CLAVE)
        ->and(DB::table('nucleo.ia_clave')->get()->toJson().DB::table('nucleo.operador_accion')->get()->toJson())->not->toContain(Ia::CLAVE)->toContain('ia.guardar_clave');
});

it('no guarda una clave que OpenAI rechaza ni una incompleta', function () {
    Ia::falsa()->falla(MotivoDeFallo::ClaveRechazada);

    $rechazo = Equipo::pide('POST', 'ia/clave', ['clave' => Ia::CLAVE])->assertUnprocessable()->assertJsonStructure(['campos' => ['clave']]);
    Equipo::pide('POST', 'ia/clave', ['clave' => 'x y'])->assertUnprocessable();
    expect($rechazo->getContent())->not->toContain(Ia::CLAVE)->and(ClaveGuardada::vigente('openai'))->toBeNull();
});

it('muestra el gasto de cada empresa y cambia el tope por plan', function () {
    Equipo::pide('POST', 'ia/topes', ['plan' => 'local', 'tope_cent' => 1500])->assertNoContent();
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('ia_consumo_mes')->insert([
        'tenant_id' => $this->a->id, 'mes' => now('America/Lima')->startOfMonth()->toDateString(), 'costo_mc' => 7000, 'tope_mc' => 900000,
    ]));

    $vista = Equipo::pide('GET', 'ia')->assertOk()->json();
    expect(array_column($vista['topes'], 'tope_mc', 'plan')['local'])->toBe(1500000)
        ->and(collect($vista['empresas'])->firstWhere('id', $this->a->id))->toMatchArray(['costo_mc' => 7000, 'tope_mc' => 1500000])
        ->and(collect($vista['empresas'])->firstWhere('id', $this->b->id)['costo_mc'])->toBe(0);
});
