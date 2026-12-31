<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Application\Comercial\CalcularSugerencias;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Comercial\DatosComerciales;
use Tests\Acceso\Entrada;
use Tests\Comercial\Servidor\ComercialDePrueba as Comercial;

conDosEmpresas();

beforeEach(function () {
    Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $this->platos = Comercial::platos($this->a);
    $this->vender = fn (string ...$platos) => Tenancy::ejecutarComo($this->a->id, function () use ($platos): string {
        $hoy = now('America/Lima')->toDateString();
        $ventaId = (string) Str::uuid();
        DB::table('venta')->insert(['id' => $ventaId, 'tenant_id' => $this->a->id, 'dia_operativo' => $hoy, 'local_id' => $this->a->localId, 'dispositivo_id' => (string) Str::uuid(), 'canal' => 'salon', 'abierta_en' => now(), 'estado' => 'cobrada']);
        foreach ($platos as $plato) {
            DB::table('venta_detalle')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $this->a->id, 'venta_id' => $ventaId, 'dia_operativo' => $hoy, 'producto_id' => $this->platos[$plato], 'nombre' => $plato, 'cantidad_mil' => 1000, 'precio_unit_cent' => 100,
                'total_cent' => 100, 'afectacion_igv' => '20', 'tasa_bp' => 0, 'valor_venta_cent' => 100, 'igv_cent' => 0, 'costo_unit_mc' => 0, 'agregado_en' => now()]);
        }

        return $ventaId;
    });
    $this->sugerencias = fn () => Tenancy::ejecutarComo($this->a->id, fn () => DatosComerciales::para($this->a->localId)['sugerencia']);
});

it('aprende qué se pide junto y pone primero las reglas del cliente', function () {
    foreach (range(1, 6) as $vez) {
        ($this->vender)('pollo', 'papas');
        ($this->vender)('gaseosa');
    }
    ($this->vender)('pollo', 'gaseosa');
    expect(Tenancy::ejecutarComo($this->a->id, fn () => CalcularSugerencias::delLocal($this->a->localId)))->toBe(2);
    $regla = Comercial::pedir('POST', 'reglas-maridaje', ['producto_id' => $this->platos['pollo'], 'sugerir_producto_id' => $this->platos['chicha'], 'texto' => '¿Una chicha helada?'])->assertCreated()->assertJson(['plato' => 'Pollo', 'sugerido' => 'Chicha'])->json('id');
    $delPollo = array_values(array_filter(($this->sugerencias)(), fn (array $fila) => $fila['producto_id'] === $this->platos['pollo']));
    expect(array_column($delPollo, 'sugerir_producto_id'))->toBe([$this->platos['chicha'], $this->platos['papas']])->and(array_column($delPollo, 'orden'))->toBe([1, 2])->and($delPollo[0]['fuente'])->toBe('regla');
    Comercial::pedir('GET', "locales/{$this->a->localId}/sugerencias")->assertOk()->assertJsonCount(2, 'datos')->assertJsonPath('datos.0.juntos', 6);

    Comercial::pedir('POST', 'reglas-maridaje', ['producto_id' => $this->platos['pollo'], 'sugerir_producto_id' => $this->platos['chicha']])->assertConflict()->assertJsonPath('codigo', 'regla_repetida');
    Comercial::pedir('POST', 'reglas-maridaje', ['producto_id' => $this->platos['pollo'], 'sugerir_producto_id' => $this->platos['pollo']])->assertUnprocessable();
    Comercial::pedir('POST', "reglas-maridaje/$regla/baja", ['motivo' => 'x'])->assertNoContent();
    expect(array_column(($this->sugerencias)(), 'fuente'))->toBe(['historial', 'historial']);
});

it('mide cuántas sugerencias se aceptan', function () {
    foreach ([true, false, false] as $aceptada) {
        $ventaId = ($this->vender)('pollo');
        Tenancy::ejecutarComo($this->a->id, fn () => DB::table('sugerencia_mostrada')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $this->a->id, 'local_id' => $this->a->localId, 'venta_id' => $ventaId, 'dia_operativo' => now('America/Lima')->toDateString(),
            'producto_id' => $this->platos['pollo'], 'sugerir_producto_id' => $this->platos['papas'], 'fuente' => 'regla', 'mostrada_en' => now(), 'aceptada' => $aceptada, 'importe_cent' => $aceptada ? 800 : 0]));
    }
    $hoy = now('America/Lima')->toDateString();
    Comercial::pedir('GET', "reportes/sugerencias?desde=$hoy&hasta=$hoy")->assertOk()
        ->assertJson(['datos' => [['plato' => 'Pollo', 'sugerido' => 'Papas', 'mostradas' => 3, 'aceptadas' => 1, 'aceptacion_bp' => 3333, 'venta_neta_cent' => 800]]]);
});
