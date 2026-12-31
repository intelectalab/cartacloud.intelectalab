<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Comercial\DatosComerciales;
use Tests\Acceso\Entrada;
use Tests\Comercial\Servidor\ComercialDePrueba as Comercial;

conDosEmpresas();

beforeEach(function () {
    Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    Entrada::persona($this->a->id, 'Memo', RolDeFabrica::Mozo, $this->a->localId);
    $this->platos = Comercial::platos($this->a);
    $this->usar = fn (int $promocionId, ?int $cuponId = null, ?int $clienteId = null) => Tenancy::ejecutarComo($this->a->id, function () use ($promocionId, $cuponId, $clienteId) {
        DB::table('venta')->where('id', $this->a->ventaId)->update(['estado' => 'cobrada', 'cliente_id' => $clienteId]);
        DB::table('venta_promocion')->insert(['tenant_id' => $this->a->id, 'venta_id' => $this->a->ventaId, 'dia_operativo' => '2026-12-15', 'promocion_id' => $promocionId, 'cupon_id' => $cuponId, 'descuento_cent' => 500]);
        DB::table('cupon')->where('id', $cuponId)->update(['usos' => 1]);
    });
});

it('crea una promoción y completa su regla', function () {
    $id = Comercial::pedir('POST', 'promociones', Comercial::promocion(['regla' => ['porcentaje_bp' => 2000, 'categoria_ids' => [$this->platos['categoria']], 'dias' => [2], 'hora_desde' => '12:00', 'hora_hasta' => '16:00']]))
        ->assertCreated()->assertJson(['estado' => 'vigente', 'usos' => 0, 'locales' => [], 'requiere_cupon' => false])->assertJsonPath('regla.producto_ids', [])->json('id');
    Comercial::pedir('PATCH', "promociones/$id", ['nombre' => 'Martes', 'hasta' => '2027-03-31'])->assertOk()->assertJson(['nombre' => 'Martes', 'hasta' => '2027-03-31'])->assertJsonPath('regla.dias', [2]);
    Comercial::pedir('POST', "promociones/$id/baja", ['motivo' => 'Terminó'])->assertNoContent();
    Comercial::pedir('GET', "promociones/$id")->assertJson(['estado' => 'archivada', 'activa' => false]);
    Comercial::pedir('POST', "promociones/$id/alta")->assertNoContent();
    expect(Comercial::bitacora($this->a))->toBe(['carta.crear', 'carta.editar', 'carta.archivar', 'carta.reactivar']);
});

it('rechaza una promoción que no se puede calcular', function (array $cambios, string $campo) {
    Comercial::pedir('POST', 'promociones', Comercial::promocion($cambios))->assertUnprocessable()->assertJsonValidationErrorFor($campo, 'campos');
})->with([
    'sin porcentaje' => [['regla' => ['tope_cent' => 100]], 'regla.porcentaje_bp'],
    'paga más de lo que lleva' => [['tipo' => 'nxm', 'regla' => ['lleva' => 2, 'paga' => 2]], 'regla.paga'],
    'una sola hora' => [['regla' => ['porcentaje_bp' => 100, 'hora_desde' => '12:00']], 'regla.hora_hasta'],
    'termina antes de empezar' => [['desde' => '2027-05-02', 'hasta' => '2027-05-01'], 'hasta'],
    'empezó ayer' => [['desde' => '2026-01-01'], 'desde'],
    'plato que no existe' => [['regla' => ['porcentaje_bp' => 100, 'producto_ids' => [999999999]]], 'regla.producto_ids'],
]);

it('una promoción usada solo cambia de nombre, final y límites', function () {
    $id = Comercial::pedir('POST', 'promociones', Comercial::promocion())->json('id');
    ($this->usar)($id);
    Comercial::pedir('PATCH', "promociones/$id", ['regla' => ['porcentaje_bp' => 5000]])->assertConflict()->assertJsonPath('codigo', 'promocion_usada');
    Comercial::pedir('PATCH', "promociones/$id", ['nombre' => 'Otra', 'usos_maximos' => 10, 'hasta' => '2027-12-31'])->assertOk()->assertJson(['usos' => 1, 'usos_maximos' => 10]);
});

it('crea cupones propios o al azar y los comprueba', function () {
    $sinCupon = Comercial::pedir('POST', 'promociones', Comercial::promocion())->json('id');
    Comercial::pedir('POST', "promociones/$sinCupon/cupones", ['cantidad' => 2])->assertConflict()->assertJsonPath('codigo', 'promocion_sin_cupon');
    $id = Comercial::pedir('POST', 'promociones', Comercial::promocion(['requiere_cupon' => true]))->json('id');
    Comercial::pedir('POST', "promociones/$id/cupones", ['codigo' => ' verano10 ', 'usos_maximos' => 1])->assertCreated()->assertJson(['codigos' => ['VERANO10']]);
    Comercial::pedir('POST', "promociones/$id/cupones", ['codigo' => 'Verano10'])->assertConflict()->assertJsonPath('codigo', 'cupon_repetido');
    Comercial::pedir('POST', "promociones/$id/cupones", [])->assertUnprocessable();
    expect(array_unique(Comercial::pedir('POST', "promociones/$id/cupones", ['cantidad' => 50])->assertCreated()->json('codigos')))->toHaveCount(50);
    $cupon = Comercial::pedir('GET', "promociones/$id/cupones?q=verano")->assertOk()->assertJsonCount(1, 'datos')->json('datos.0.id');

    $comprobar = fn (string $codigo = 'verano10') => Comercial::pedir('POST', 'cupones/comprobacion', ['codigo' => $codigo, 'local_id' => $this->a->localId])->assertOk();
    $comprobar()->assertJson(['disponible' => true, 'cupon_id' => $cupon, 'promocion_id' => $id]);
    $comprobar('NADA')->assertJson(['disponible' => false, 'motivo' => 'no_existe', 'cupon_id' => null]);
    ($this->usar)($id, $cupon);
    $comprobar()->assertJson(['disponible' => false, 'motivo' => 'sin_usos']);
    Comercial::pedir('POST', "cupones/$cupon/baja", ['motivo' => 'x'])->assertNoContent();
    $comprobar()->assertJson(['disponible' => false, 'motivo' => 'archivado']);
});

it('el equipo recibe solo las promociones y cupones que puede usar', function () {
    $crear = fn (array $cambios) => Comercial::pedir('POST', 'promociones', Comercial::promocion($cambios))->assertCreated()->json('id');
    $propia = $crear(['locales' => [$this->a->localId], 'usos_maximos' => 5]);
    $archivada = $crear([]);
    Comercial::pedir('POST', "promociones/$archivada/baja", ['motivo' => 'x']);
    $otroLocal = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('local')->insertGetId(['tenant_id' => $this->a->id, 'nombre' => 'Sur', 'direccion' => 'x']));
    $crear(['locales' => [$otroLocal]]);
    $conCupon = $crear(['requiere_cupon' => true]);
    Comercial::pedir('POST', "promociones/$conCupon/cupones", ['codigo' => 'HOLA', 'usos_maximos' => 3]);
    $datos = Tenancy::ejecutarComo($this->a->id, fn () => DatosComerciales::para($this->a->localId));
    expect(array_column($datos['promocion'], 'disponibles', 'id'))->toBe([$propia => 5, $conCupon => null])
        ->and($datos['cupon'])->toHaveCount(1)->and($datos['cupon'][0])->toMatchArray(['codigo' => 'HOLA', 'promocion_id' => $conCupon, 'disponibles' => 3]);
});

it('informa lo que dio cada promoción', function () {
    $id = Comercial::pedir('POST', 'promociones', Comercial::promocion())->json('id');
    ($this->usar)($id);
    Comercial::pedir('GET', 'reportes/promociones?desde=2026-12-01&hasta=2026-12-31')->assertOk()->assertJsonCount(1, 'datos')
        ->assertJson(['datos' => [['promocion_id' => $id, 'usos' => 1, 'descuento_cent' => 500, 'clientes_nuevos' => 0]]]);
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('venta')->where('id', $this->a->ventaId)->update(['estado' => 'anulada']));
    Comercial::pedir('GET', 'reportes/promociones?desde=2026-12-01&hasta=2026-12-31')->assertJsonCount(0, 'datos');
    Comercial::pedir('GET', 'promociones', [], 'Memo')->assertForbidden();
});
