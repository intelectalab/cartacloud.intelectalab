<?php

use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Pos\Application\Comercial\ConsultarConsumos;
use Pos\Domain\Costeo\Ingrediente;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Carta\Modificador;
use Tests\Acceso\Entrada;
use Tests\Carta\CartaDePrueba;
use Tests\Comercial\Servidor\ComercialDePrueba as Comercial;
use Tests\Costeo\Servidor\Cocina;

conDosEmpresas();

beforeEach(function () {
    $ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $carta = CartaDePrueba::crear($this->a);
    Tenancy::ejecutarComo($this->a->id, function () use ($carta, $ana) {
        PersonaActual::fijar($ana);
        $this->opcion = Modificador::query()->where('grupo_id', $carta['grupoId'])->value('id');
        $this->queso = Cocina::insumo('Queso');
        $this->pan = Cocina::insumo('Pan');
        Cocina::comprar($this->a->localId, $this->queso, 1000, 3000);
        $this->plato = Cocina::plato('Hamburguesa', $carta['categoriaId'], [new Ingrediente($this->pan, 100_000, 10_000), new Ingrediente($this->queso, 20_000, 10_000)]);
    });
    $this->consumo = fn (array $linea) => Tenancy::ejecutarComo($this->a->id, fn () => app(ConsultarConsumos::class)->de($this->a->localId, ['l' => $linea], now()->addMinute()->toIso8601ZuluString()));
});

it('guarda lo que una opción suma o quita y lo descuenta al vender', function () {
    $ruta = "modificadores/$this->opcion/insumos";
    Comercial::pedir('POST', $ruta, ['insumos' => [['insumo_id' => $this->queso, 'delta_mil' => 30_000], ['insumo_id' => $this->pan, 'delta_mil' => -500_000]]])->assertOk()->assertJsonCount(2, 'insumos')->assertJsonPath('insumos.0.nombre', 'Queso');
    $sin = ($this->consumo)(['producto_id' => $this->plato]);
    $con = ($this->consumo)(['producto_id' => $this->plato, 'modificadores' => [['modificador_id' => $this->opcion]]]);
    expect($sin->insumos(['l' => 2000]))->toEqual([$this->pan => 200_000, $this->queso => 40_000])
        ->and(array_filter($con->insumos(['l' => 2000])))->toBe([$this->queso => 100_000])->and($con->costoUnitMc('l'))->toBeGreaterThan($sin->costoUnitMc('l'));

    Comercial::pedir('POST', $ruta, ['insumos' => [['insumo_id' => $this->queso, 'delta_mil' => 0]]])->assertUnprocessable();
    Comercial::pedir('POST', $ruta, ['insumos' => []])->assertOk()->assertJsonCount(0, 'insumos');
    Comercial::pedir('GET', $ruta)->assertJsonCount(0, 'insumos');
});

it('descuenta los insumos de cada plato del combo', function () {
    $consumo = ($this->consumo)(['producto_id' => null, 'componentes' => [['id' => 'c', 'producto_id' => $this->plato, 'cantidad_mil' => 2000]]]);
    expect($consumo->insumos(['l' => 1000]))->toEqual([$this->pan => 200_000, $this->queso => 40_000])->and($consumo->costoUnitMc('l'))->toBe(2 * $consumo->costoDelComponenteMc('l', 'c'));
});
