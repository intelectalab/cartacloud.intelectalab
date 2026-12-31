<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Cadena\Contrato;
use Pos\Infrastructure\Cadena\PuertaDeLaRed;
use Pos\Infrastructure\Cadena\Red;
use Tests\Acceso\Entrada;
use Tests\Cadena\Servidor\Marca;

conDosEmpresas();

beforeEach(function () {
    Marca::duenos($this->a, $this->b);
});

it('una marca no enlaza a otra empresa por su cuenta', function () {
    Marca::vender($this->b, Marca::mesPasado('-10'), 100000);
    $red = Tenancy::ejecutarComo($this->a->id, fn () => Red::query()->create([
        'franquiciado_empresa_id' => $this->b->id, 'nombre' => 'x', 'ruc' => '20222222222', 'razon_social' => 'x', 'regalia_bp' => 1, 'desde' => '2026-01-01', 'comparte_reportes' => true,
    ])->refresh());

    expect(Tenancy::ejecutarComo($this->a->id, fn () => PuertaDeLaRed::ventasDe($red, Marca::mesPasado('-01'), Marca::finDelMesPasado())))->toBeNull();
    Marca::pedir('GET', "franquicias/$red->id/calculo")->assertStatus(409)->assertJsonPath('codigo', 'no_comparte_ventas');
});

it('la marca solo ve los totales que la franquicia autorizó', function () {
    Marca::vender($this->b, Marca::mesPasado('-10'), 100000, 10500);
    $id = Marca::unir();

    $visto = Marca::pedir('GET', "franquicias/$id/calculo")->assertOk()->json();
    expect($visto)->toBe([
        'desde' => Marca::mesPasado('-01'), 'hasta' => Marca::finDelMesPasado(), 'mes_terminado' => true, 'venta_neta_cent' => 100000,
        'regalia_bp' => 600, 'marketing_bp' => 200, 'regalia_cent' => 6000, 'marketing_cent' => 2000, 'total_cent' => 8000,
    ]);
    Marca::pedir('GET', "locales/{$this->b->localId}")->assertNotFound();

    Marca::pedir('PATCH', 'mi-marca', ['comparte_reportes' => false], 'Franco')->assertNoContent();
    Marca::pedir('GET', "franquicias/$id/calculo")->assertStatus(409)->assertJsonPath('codigo', 'no_comparte_ventas');
    Marca::pedir('GET', "franquicias/$id")->assertJsonPath('comparte_reportes', false);
    Marca::pedir('GET', 'reportes/franquicias', ['desde' => Marca::mesPasado('-01'), 'hasta' => Marca::finDelMesPasado()])->assertJsonPath('datos.0.venta_neta_cent', null)->assertJsonPath('datos.0.comparte_reportes', false);
});

it('la autorización vale aunque la matriz cambie su propia copia', function () {
    $id = Marca::unir(comparte: false);
    Marca::vender($this->b, Marca::mesPasado('-10'), 100000);
    Tenancy::ejecutarComo($this->a->id, fn () => Red::query()->whereKey($id)->update(['comparte_reportes' => true]));

    Marca::pedir('GET', "franquicias/$id/calculo")->assertStatus(409);
});

it('al terminar se cierran las dos partes', function (string $quien) {
    $id = Marca::unir();
    $quien === 'Franco'
        ? Marca::pedir('POST', 'mi-marca/baja', ['motivo' => 'Cambio de marca'], 'Franco')->assertNoContent()
        : Marca::pedir('POST', "franquicias/$id/baja", ['motivo' => 'Fin del contrato'])->assertNoContent();

    Marca::pedir('GET', 'mi-marca', quien: 'Franco')->assertExactJson(['marca' => null]);
    expect(Marca::pedir('GET', "franquicias/$id")->json('terminada_en'))->not->toBeNull();
    Marca::pedir('GET', "franquicias/$id/calculo")->assertStatus(409);
    Marca::pedir('POST', "franquicias/$id/baja", ['motivo' => 'x'])->assertStatus(409)->assertJsonPath('codigo', 'franquicia_terminada');
})->with(['Franco', 'Marca']);

it('la carta de la marca solo llega con contrato y red vigentes', function () {
    Marca::unir();
    $contrato = Tenancy::ejecutarComo($this->b->id, fn () => Contrato::query()->firstOrFail());
    Tenancy::ejecutarComo($this->a->id, fn () => Red::query()->update(['terminada_en' => DB::raw('now()'), 'terminada_motivo' => 'x']));

    expect(Tenancy::ejecutarComo($this->b->id, fn () => PuertaDeLaRed::cartaDe($contrato)))->toBeNull();
});

it('el código solo sirve al RUC invitado, una vez y mientras no venza', function () {
    $ajeno = Marca::invitar(['ruc' => '20333333333']);
    Marca::pedir('POST', 'mi-marca/invitacion', ['codigo' => $ajeno], 'Franco')->assertStatus(409)->assertJsonPath('codigo', 'codigo_de_franquicia_invalido');
    Marca::pedir('POST', 'mi-marca/invitacion', ['codigo' => 'nada'], 'Franco')->assertStatus(409);

    $primero = Marca::invitar();
    $segundo = Marca::invitar();
    Marca::pedir('POST', 'mi-marca/invitacion', ['codigo' => $primero], 'Franco')->assertStatus(409);
    Marca::pedir('POST', 'mi-marca/invitacion', ['codigo' => $segundo], 'Franco')->assertOk()->assertJson(['marca' => 'Pollería', 'regalia_bp' => 600, 'marketing_bp' => 200, 'desde' => '2026-01-01']);

    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('franquicia_invitacion')->update(['vence_en' => '2020-01-01']));
    Marca::pedir('POST', 'mi-marca', ['codigo' => $segundo, 'comparte_reportes' => true], 'Franco')->assertStatus(409);

    $tercero = Marca::invitar();
    Marca::pedir('POST', 'mi-marca', ['codigo' => $tercero, 'comparte_reportes' => true], 'Franco')->assertNoContent();
    Marca::pedir('POST', 'mi-marca', ['codigo' => $tercero, 'comparte_reportes' => true], 'Franco')->assertStatus(409)->assertJsonPath('codigo', 'ya_tiene_marca');
});

it('limita los intentos con códigos', function () {
    config(['cadena.intentos_con_codigo' => 2]);
    foreach ([409, 409, 429] as $estado) {
        Marca::pedir('POST', 'mi-marca/invitacion', ['codigo' => 'nada'], 'Franco')->assertStatus($estado);
    }
});

it('la bitácora de cada empresa no nombra personas de la otra', function () {
    Marca::unir();

    expect(Marca::bitacora($this->a, 'franquicia.unir'))->toBe([['accion' => 'franquicia.unir', 'usuario_id' => null]]);
    expect(Marca::bitacora($this->b, 'franquicia.unir')[0]['usuario_id'])->not->toBeNull();
});

it('solo quien gestiona la franquicia entra', function () {
    Entrada::persona($this->a->id, 'Admi', RolDeFabrica::Administrador);
    foreach (['franquicias', 'regalias', 'carta-maestra', 'mi-marca', 'reportes/franquicias'] as $ruta) {
        Marca::pedir('GET', $ruta, quien: 'Admi')->assertForbidden();
    }
});
