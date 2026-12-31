<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Configuracion\Impresora;
use Tests\Acceso\Entrada;
use Tests\Carta\CartaDePrueba;
use Tests\Dispositivos\EquipoDePrueba;
use Tests\Nodo\NodoDePrueba;

conDosEmpresas();

beforeEach(function () {
    Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    Entrada::persona($this->b->id, 'Beto', RolDeFabrica::Dueno);
    $this->mozo = Entrada::persona($this->a->id, 'Memo', RolDeFabrica::Mozo, $this->a->localId);
    $this->areaId = CartaDePrueba::crear($this->a)['areaId'];
    $this->nodo = NodoDePrueba::registrar($this->a);
});

function comandaDeA(array $cambios = []): array
{
    return NodoDePrueba::comanda(test()->areaId, test()->mozo, $cambios);
}

function enLaBaseDeA(string $tabla): array
{
    return Tenancy::ejecutarComo(test()->a->id, fn () => DB::table($tabla)->get()->map(fn (object $fila) => (array) $fila)->all());
}

it('guarda la comanda y su impresión una sola vez aunque se repita el envío', function () {
    $impresora = Tenancy::ejecutarComo($this->a->id, fn () => Impresora::query()->create(['local_id' => $this->a->localId, 'nombre' => 'Cocina', 'ip' => '10.0.0.5', 'uso' => 'comanda'])->id);
    $comanda = comandaDeA();
    $impresion = NodoDePrueba::impresion($comanda, ['impresora_id' => $impresora]);
    foreach ([1, 2] as $vez) {
        $this->nodo->subir([$comanda], [$impresion])->assertOk()->assertExactJson(['recibidas' => 1, 'rechazadas' => []]);
    }
    expect(enLaBaseDeA('comanda'))->toHaveCount(1)
        ->and(enLaBaseDeA('comanda')[0])->toMatchArray(['mesa_texto' => 'Mesa 1', 'estado' => 'recibido', 'local_id' => $this->a->localId])
        ->and(enLaBaseDeA('comanda')[0]['recibida_en'])->not->toBeNull()
        ->and(enLaBaseDeA('comanda_item'))->toHaveCount(1)
        ->and(enLaBaseDeA('comanda_impresion'))->toHaveCount(1)
        ->and(enLaBaseDeA('comanda_impresion')[0])->toMatchArray(['resultado' => 'impresa', 'impresora_id' => $impresora, 'intento' => 1]);
    $this->nodo->subir([], [[...$impresion, 'intento' => 2, 'resultado' => 'error', 'error' => 'sin_papel']])->assertOk();
    expect(enLaBaseDeA('comanda_impresion'))->toHaveCount(2);
});

it('guarda un combo repartido en varios platos de la misma línea', function () {
    $linea = (string) Str::uuid();
    $plato = fn (string $texto): array => ['id' => (string) Str::uuid(), 'linea_id' => $linea, 'cantidad_mil' => 1000, 'texto' => $texto, 'modificadores' => array_fill(0, 60, 'sin sal')];
    $this->nodo->subir([comandaDeA(['items' => [$plato('Anticucho'), $plato(str_repeat('a', 300))]])])
        ->assertOk()->assertExactJson(['recibidas' => 1, 'rechazadas' => []]);
    expect(array_column(enLaBaseDeA('comanda_item'), 'venta_detalle_id'))->toBe([$linea, $linea]);
});

it('el estado solo avanza y guarda sus horas', function () {
    $comanda = comandaDeA();
    $enPreparacion = [...$comanda, 'estado' => 'en_preparacion', 'en_preparacion_en' => '2026-12-31T18:02:00.000Z'];
    $listo = [...$enPreparacion, 'estado' => 'listo', 'listo_en' => '2026-12-31T18:10:00.000Z'];
    foreach ([$comanda, $listo, $enPreparacion] as $envio) {
        $this->nodo->subir([$envio])->assertOk();
    }
    $guardada = enLaBaseDeA('comanda')[0];
    expect($guardada['estado'])->toBe('listo')
        ->and($guardada['en_preparacion_en'])->toContain('18:02:00')
        ->and($guardada['listo_en'])->toContain('18:10:00');
});

it('sigue a la cuenta cuando se cambia de mesa o se une', function () {
    $comanda = comandaDeA();
    $this->nodo->subir([$comanda])->assertOk();
    $unida = (string) Str::uuid();
    $this->nodo->subir([[...$comanda, 'venta_id' => $unida, 'mesa_texto' => 'Mesa 7', 'estado' => 'listo']])->assertOk()->assertJson(['rechazadas' => []]);
    expect(enLaBaseDeA('comanda'))->toHaveCount(1)
        ->and(enLaBaseDeA('comanda')[0])->toMatchArray(['venta_id' => $unida, 'mesa_texto' => 'Mesa 7', 'estado' => 'listo']);
});

it('una comanda mala no detiene a las demás y queda por revisar', function () {
    $buena = comandaDeA();
    $areaAjena = CartaDePrueba::crear($this->b)['areaId'];
    $malas = [comandaDeA(['area_preparacion_id' => $areaAjena]), comandaDeA(['items' => []]), comandaDeA(['items' => $buena['items']]), 'nada'];
    foreach ([1, 2] as $vez) {
        $respuesta = $this->nodo->subir([$buena, ...$malas], [NodoDePrueba::impresion($malas[0])])->assertOk();
    }
    expect(enLaBaseDeA('comanda'))->toHaveCount(1)
        ->and($respuesta->json('recibidas'))->toBe(1)
        ->and($respuesta->json('rechazadas.*.motivo'))->toBe(['datos_invalidos', 'datos_invalidos', 'ya_registrado', 'datos_invalidos'])
        ->and(enLaBaseDeA('comanda_impresion'))->toBe([])
        ->and(array_column(enLaBaseDeA('bandeja_revision'), 'tipo'))->toBe(array_fill(0, 4, 'rechazo_sync'));
});

it('no toca comandas de otra empresa', function () {
    $comanda = comandaDeA();
    $this->nodo->subir([$comanda])->assertOk();
    $area = CartaDePrueba::crear($this->b)['areaId'];
    $deB = NodoDePrueba::registrar($this->b, 'Beto');
    $deB->subir([[...$comanda, 'area_preparacion_id' => $area, 'estado' => 'entregado']], [NodoDePrueba::impresion($comanda)])->assertOk()->assertJson(['recibidas' => 0]);
    expect(enLaBaseDeA('comanda')[0]['estado'])->toBe('recibido')->and(enLaBaseDeA('comanda_impresion'))->toBe([]);
});

it('una persona que ya no existe no impide guardar la comanda', function () {
    $this->nodo->subir([comandaDeA(['mozo_id' => 999999999])])->assertOk()->assertJson(['recibidas' => 1]);
    expect(enLaBaseDeA('comanda')[0]['mozo_id'])->toBeNull();
});

it('retirado todavía entrega lo que le faltaba, pero sin registrarse no', function () {
    EquipoDePrueba::enElPanel('Ana', "nodos/{$this->nodo->id}/retiro", ['motivo' => 'Cambiamos la computadora'])->assertNoContent();
    $this->nodo->subir([comandaDeA()])->assertOk()->assertJson(['recibidas' => 1]);
    test()->withToken('')->postJson('v1/nodo/comandas', ['comandas' => [], 'impresiones' => []])->assertUnauthorized();
});

it('limita cuántas comandas llegan juntas', function () {
    $this->nodo->subir(array_fill(0, 101, comandaDeA()))->assertUnprocessable();
});
