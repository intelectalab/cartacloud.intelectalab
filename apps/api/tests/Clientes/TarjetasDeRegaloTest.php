<?php

use Core\Api\Problema;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Application\Clientes\TarjetasDeRegalo;
use Pos\Domain\Permisos\RolDeFabrica;
use Tests\Acceso\Entrada;
use Tests\Clientes\ClientesDePrueba as Clientes;

conDosEmpresas();

beforeEach(function () {
    $this->dueno = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    Entrada::persona($this->a->id, 'Caro', RolDeFabrica::Cajero, $this->a->localId);
});

function conTarjetas(Closure $hacer): mixed
{
    return Tenancy::ejecutarComo(test()->a->id, function () use ($hacer): mixed {
        PersonaActual::fijar(test()->dueno);

        return $hacer();
    });
}

it('emite, muestra y consulta una tarjeta', function () {
    $tarjeta = Clientes::pedir('POST', 'tarjetas-regalo', ['monto_cent' => 20000, 'vence_en' => now()->addYear()->toDateString()])->assertCreated()
        ->assertJsonPath('estado', 'vigente')->assertJsonPath('movimientos.0.tipo', 'carga')->json();
    expect($tarjeta['codigo'])->toMatch('/^([A-Z2-9]{4}-){3}[A-Z2-9]{4}$/');

    $lista = Clientes::pedir('GET', 'tarjetas-regalo')->assertJsonPath('datos.0.terminacion', substr($tarjeta['codigo'], -4))->json('datos.0');
    expect($lista)->not->toHaveKey('codigo');
    $consulta = ['local_id' => $this->a->localId, 'codigo' => strtolower($tarjeta['codigo'])];
    Clientes::pedir('POST', 'tarjetas-regalo/consulta', $consulta, 'Caro')->assertOk()->assertJsonPath('saldo_cent', 20000);
    Clientes::pedir('POST', 'tarjetas-regalo/consulta', [...$consulta, 'codigo' => 'NOEXISTE'], 'Caro')->assertConflict()->assertJsonPath('codigo', 'tarjeta_no_disponible');
    Clientes::pedir('POST', 'tarjetas-regalo', ['monto_cent' => 20000], 'Caro')->assertForbidden();
    Clientes::pedir('POST', 'tarjetas-regalo', ['monto_cent' => 20000, 'vence_en' => now()->subDays(2)->toDateString()])->assertUnprocessable();
});

it('consume una sola vez cada operación y nunca más que el saldo', function () {
    conTarjetas(function (): void {
        $clave = (string) Str::uuid();
        $tarjeta = TarjetasDeRegalo::emitir(10000, null, null, $clave);
        expect(TarjetasDeRegalo::emitir(10000, null, null, $clave)->id)->toBe($tarjeta->id);
        $consumo = (string) Str::uuid();
        $primero = TarjetasDeRegalo::consumir($tarjeta->codigo, 4000, $consumo);
        expect(TarjetasDeRegalo::consumir($tarjeta->codigo, 4000, $consumo)->id)->toBe($primero->id)
            ->and($tarjeta->refresh()->saldo_cent)->toBe(6000)
            ->and(fn () => TarjetasDeRegalo::consumir($tarjeta->codigo, 3000, $consumo))->toThrow(Problema::class, 'clave_reutilizada')
            ->and(fn () => TarjetasDeRegalo::consumir($tarjeta->codigo, 6001, (string) Str::uuid()))->toThrow(Problema::class, 'saldo_insuficiente')
            ->and(fn () => TarjetasDeRegalo::anular($tarjeta->id, 'x'))->toThrow(Problema::class, 'tarjeta_consumida');
    });
});

it('anula solo la que no se usó', function () {
    $id = Clientes::pedir('POST', 'tarjetas-regalo', ['monto_cent' => 5000])->json('id');
    Clientes::pedir('POST', "tarjetas-regalo/$id/anulacion", [])->assertUnprocessable();
    Clientes::pedir('POST', "tarjetas-regalo/$id/anulacion", ['motivo' => 'Se emitió por error'])->assertOk()->assertJsonPath('estado', 'anulada')->assertJsonPath('saldo_cent', 0);
});

it('dice cuánto se debe y separa lo vencido', function () {
    conTarjetas(function (): void {
        $emitir = function (int $monto, int $dias, ?string $vence = null): void {
            DB::table('tarjeta_regalo')->where('id', TarjetasDeRegalo::emitir($monto, null)->id)->update(['creada_en' => now()->subDays($dias), 'vence_en' => $vence]);
        };
        $emitir(1000, 1);
        $emitir(2000, 40);
        $emitir(4000, 200);
        $emitir(8000, 400, now()->subDays(3)->toDateString());
    });
    Clientes::pedir('GET', 'reportes/pasivo-tarjetas-regalo')->assertOk()
        ->assertJson(['saldo_total_cent' => 7000, 'tarjetas' => 3, 'saldo_vencido_cent' => 8000, 'tarjetas_vencidas' => 1])
        ->assertJsonPath('por_antiguedad.*.saldo_cent', [1000, 2000, 4000]);
});
