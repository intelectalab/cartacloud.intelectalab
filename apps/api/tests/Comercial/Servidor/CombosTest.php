<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Carta\Producto;
use Pos\Infrastructure\Comercial\DatosComerciales;
use Tests\Acceso\Entrada;
use Tests\Comercial\Servidor\ComercialDePrueba as Comercial;

conDosEmpresas();

beforeEach(function () {
    Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    Entrada::persona($this->a->id, 'Coco', RolDeFabrica::Cocina, $this->a->localId);
    $this->platos = Comercial::platos($this->a);
    $this->combo = ['nombre' => 'Combo familiar', 'categoria_id' => $this->platos['categoria'], 'componentes' => [
        ['producto_id' => $this->platos['pollo'], 'cantidad' => 1],
        ['producto_id' => $this->platos['gaseosa'], 'cantidad' => 2, 'sustitutos' => [['producto_id' => $this->platos['chicha'], 'recargo_cent' => 300]]],
    ]];
});

it('crea un combo con sus platos y sustitutos, y lo lista aparte', function () {
    $combo = Comercial::pedir('POST', 'combos', $this->combo)->assertCreated()->assertJson(['nombre' => 'Combo familiar', 'tipo' => 'combo', 'activo' => true])
        ->assertJsonPath('componentes.1.cantidad_mil', 2000)->assertJsonPath('componentes.1.sustitutos.0', ['producto_id' => $this->platos['chicha'], 'nombre' => 'Chicha', 'activo' => true, 'recargo_cent' => 300]);
    Comercial::pedir('GET', 'combos')->assertOk()->assertJsonCount(1, 'datos')->assertJsonPath('datos.0.id', $combo->json('id'));
    expect(Comercial::bitacora($this->a))->toBe(['carta.crear', 'combo.cambiar']);
});

it('cambia los platos sin borrar los anteriores', function () {
    $id = Comercial::pedir('POST', 'combos', $this->combo)->json('id');
    $nuevos = [['producto_id' => $this->platos['papas'], 'cantidad' => 1], ['producto_id' => $this->platos['gaseosa'], 'cantidad' => 1]];
    Comercial::pedir('POST', "combos/$id/componentes", ['componentes' => $nuevos])->assertOk()->assertJsonCount(2, 'componentes')
        ->assertJsonPath('componentes.0.nombre', 'Papas')->assertJsonPath('componentes.1.sustitutos', []);
    $descarga = Tenancy::ejecutarComo($this->a->id, fn () => DatosComerciales::para($this->a->localId));
    expect(array_column($descarga['combo_componente'], 'producto_id'))->toBe([$this->platos['papas'], $this->platos['gaseosa']])->and($descarga['combo_sustituto'])->toBe([])
        ->and(Tenancy::ejecutarComo($this->a->id, fn () => DB::table('combo_componente')->whereNotNull('retirado_en')->pluck('producto_id')->all()))->toBe([$this->platos['pollo']]);
});

it('rechaza un combo mal armado', function (Closure $cambio, int $estado, string $codigo) {
    $id = Comercial::pedir('POST', 'combos', $this->combo)->json('id');
    Comercial::pedir('POST', 'combos', [...$this->combo, 'componentes' => $cambio->call($this, $id)])->assertStatus($estado)->assertJsonPath('codigo', $codigo);
})->with([
    'vacío' => [fn () => [], 422, 'datos_invalidos'],
    'con otro combo' => [fn (int $id) => [['producto_id' => $id, 'cantidad' => 1]], 409, 'combo_dentro_de_combo'],
    'con un plato repetido como sustituto' => [fn () => [['producto_id' => $this->platos['pollo'], 'cantidad' => 1, 'sustitutos' => [['producto_id' => $this->platos['pollo'], 'recargo_cent' => 0]]]], 422, 'datos_invalidos'],
    'con impuestos distintos' => [function () {
        Tenancy::ejecutarComo($this->a->id, fn () => Producto::query()->whereKey($this->platos['papas'])->update(['afectacion_igv' => '20']));

        return [['producto_id' => $this->platos['pollo'], 'cantidad' => 1], ['producto_id' => $this->platos['papas'], 'cantidad' => 1]];
    }, 409, 'combo_con_impuestos_distintos'],
    'con un plato ajeno' => [fn () => [['producto_id' => Comercial::platos($this->b)['pollo'], 'cantidad' => 1]], 422, 'relacion_invalida'],
]);

it('no archiva un plato que está en un combo activo', function () {
    $id = Comercial::pedir('POST', 'combos', $this->combo)->json('id');
    foreach (['pollo', 'chicha'] as $plato) {
        Comercial::pedir('POST', "productos/{$this->platos[$plato]}/baja", ['motivo' => 'x'])->assertConflict()->assertJsonPath('codigo', 'esta_en_combo');
    }
    Comercial::pedir('POST', "productos/$id/baja", ['motivo' => 'x'])->assertNoContent();
    Comercial::pedir('POST', "productos/{$this->platos['pollo']}/baja", ['motivo' => 'x'])->assertNoContent();
});

it('un plato suelto no se cambia como combo y la cocina no los toca', function () {
    Comercial::pedir('POST', "combos/{$this->platos['pollo']}/componentes", ['componentes' => $this->combo['componentes']])->assertConflict()->assertJsonPath('codigo', 'no_es_combo');
    Comercial::pedir('GET', "combos/{$this->platos['pollo']}")->assertNotFound();
    Comercial::pedir('POST', 'combos', $this->combo, 'Coco')->assertForbidden();
});
