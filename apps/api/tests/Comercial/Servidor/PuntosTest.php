<?php

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Application\Comercial\AdministrarPuntos;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Comercial\MovimientoDePuntos;
use Tests\Acceso\Entrada;
use Tests\Clientes\ClientesDePrueba;
use Tests\Comercial\Servidor\ComercialDePrueba as Comercial;

conDosEmpresas();

beforeEach(function () {
    $ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $this->cliente = ClientesDePrueba::crear($this->a, $ana)['clienteId'];
    $this->programa = ['activo' => true, 'cent_por_punto' => 1000, 'valor_punto_cent' => 50, 'vence_meses' => 6, 'canje' => null];
});

it('configura el programa y ajusta puntos con nota', function () {
    Comercial::pedir('GET', 'programa-puntos')->assertOk()->assertJson(['activo' => false, 'cent_por_punto' => null]);
    Comercial::pedir('POST', "clientes/$this->cliente/puntos", ['puntos' => 10, 'nota' => 'Regalo'])->assertConflict()->assertJsonPath('codigo', 'sin_programa_de_puntos');
    Comercial::pedir('PATCH', 'programa-puntos', $this->programa)->assertOk()->assertExactJson($this->programa);
    Comercial::pedir('PATCH', 'programa-puntos', [...$this->programa, 'canje' => 'pago'])->assertUnprocessable();
    Comercial::pedir('POST', "clientes/$this->cliente/puntos", ['puntos' => 10, 'nota' => 'Regalo'])->assertCreated()->assertJson(['saldo' => 10, 'valor_cent' => 500, 'programa_activo' => true]);
    Comercial::pedir('POST', "clientes/$this->cliente/puntos", ['puntos' => -11, 'nota' => 'x'])->assertConflict()->assertJsonPath('codigo', 'puntos_insuficientes');
    Comercial::pedir('POST', "clientes/$this->cliente/puntos", ['puntos' => 0, 'nota' => 'x'])->assertUnprocessable();
    Comercial::pedir('GET', "clientes/$this->cliente/puntos")->assertOk()->assertJsonCount(1, 'movimientos')->assertJsonPath('movimientos.0.motivo', 'ajuste');
    expect(array_slice(Comercial::bitacora($this->a), -2))->toBe(['puntos.configurar', 'puntos.ajustar']);
});

it('vence primero los puntos más antiguos y no los gasta dos veces', function () {
    Comercial::pedir('PATCH', 'programa-puntos', $this->programa);
    Tenancy::ejecutarComo($this->a->id, function () {
        foreach ([[100, 8], [-30, 2], [40, 1]] as [$puntos, $meses]) {
            MovimientoDePuntos::query()->create(['cliente_id' => $this->cliente, 'puntos' => $puntos, 'motivo' => 'ajuste', 'creado_en' => CarbonImmutable::now()->subMonths($meses)->format('Y-m-d H:i:sP')]);
        }
        expect(AdministrarPuntos::vencer(CarbonImmutable::now()))->toBe(70)->and(AdministrarPuntos::saldo($this->cliente))->toBe(40)
            ->and(AdministrarPuntos::vencer(CarbonImmutable::now()))->toBe(0);
    });
});

it('la tarea de la noche corre para cada empresa', function () {
    $this->artisan('comercial:calcular', ['--tenant' => (string) $this->a->id])->expectsOutputToContain('Sugerencias: 0. Puntos vencidos: 0.')->assertSuccessful();
});

it('no muestra los puntos de un cliente ajeno', function () {
    Entrada::persona($this->b->id, 'Beto', RolDeFabrica::Dueno);
    Comercial::pedir('GET', "clientes/$this->cliente/puntos", [], 'Beto')->assertNotFound();
    expect(DB::table('punto_movimiento')->count())->toBe(0);
});
