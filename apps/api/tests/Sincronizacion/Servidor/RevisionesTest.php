<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Domain\Sincronizacion\ExplicacionDeRevision;
use Tests\Acceso\Entrada;
use Tests\Reportes\Cuenta;

conDosEmpresas();

beforeEach(function () {
    Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    Entrada::persona($this->a->id, 'Sara', RolDeFabrica::Supervisor, $this->a->localId);
    Entrada::persona($this->a->id, 'Memo', RolDeFabrica::Mozo, $this->a->localId);
    $this->surco = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('local')->insertGetId(['tenant_id' => $this->a->id, 'nombre' => 'Surco', 'direccion' => 'x']));
});

function porRevisar(string $tipo, array $detalle, ?string $referencia = null, ?string $referenciaId = null, ?int $localId = null): int
{
    return Tenancy::ejecutarComo(test()->a->id, fn () => DB::table('bandeja_revision')->insertGetId([
        'tenant_id' => test()->a->id, 'local_id' => $localId ?? test()->a->localId, 'tipo' => $tipo,
        'referencia_tipo' => $referencia, 'referencia_id' => $referenciaId, 'detalle' => json_encode($detalle),
    ]));
}

function revisar(string $metodo, string $ruta, array $datos = [], string $quien = 'Ana'): TestResponse
{
    return test()->withToken(Entrada::token($quien))->json($metodo, "v1/$ruta", $datos, ['Idempotency-Key' => (string) Str::uuid()]);
}

it('explica cada caso en palabras simples', function (string $tipo, array $detalle, string $titulo, string $quePaso) {
    $id = porRevisar($tipo, $detalle);

    revisar('GET', "revisiones/$id")->assertOk()->assertJson(['titulo' => $titulo, 'que_paso' => $quePaso]);
})->with([
    'importe' => ['calculo_difiere', ['diferencias' => ['total', 'linea:1']], 'Un importe no coincide', 'No coincide el total ni el plato 2.'],
    'números salteados' => ['numeracion_irregular', ['serie' => 'B001', 'esperado' => 8, 'recibido' => 11], 'Se saltaron números de comprobante', 'Se esperaba B001-8 y llegó B001-11. Faltan 3 números.'],
    'promoción' => ['calculo_difiere', ['diferencias' => ['promocion', 'saldo_de_puntos']], 'Un importe no coincide', 'No coincide la promoción ni los puntos del cliente.'],
    'reloj' => ['reloj_desfasado', ['desfase_ms' => -900000], 'El reloj de un equipo no está en hora', 'El equipo está atrasado 15 minutos.'],
    'rechazo' => ['rechazo_sync', ['operacion' => ['tipo' => 'venta.registrar'], 'motivo' => 'desconocido'], 'No se guardó una venta', 'CartaCloud no pudo aceptarla.'],
]);

it('un tipo que todavía no conoce también se explica', function () {
    expect(ExplicacionDeRevision::de('algo_nuevo', null, [])->titulo)->toBe('Hay algo por revisar');
});

it('nombra el insumo que quedó en negativo y la venta que lo causó', function () {
    [$insumo, $venta] = Tenancy::ejecutarComo($this->a->id, fn () => [
        DB::table('insumo')->insertGetId(['tenant_id' => $this->a->id, 'nombre' => 'Pollo', 'unidad_compra' => 'kg', 'unidad_consumo' => 'g', 'factor_conversion' => 1000]),
        Cuenta::cobrada($this->a->localId, '2026-12-10', '2026-12-10 20:00+00', ['total_cent' => 4420, 'numero_pedido' => 27])->id,
    ]);
    $id = porRevisar('stock_negativo', ['cantidad_mil' => -1500, 'origen_tipo' => 'venta', 'origen_id' => $venta], 'insumo', (string) $insumo);

    revisar('GET', "revisiones/$id")->assertJsonPath('que_paso', 'Pollo quedó en -1.5 g.')->assertJsonPath('insumo_id', $insumo)
        ->assertJsonPath('venta.total_cent', 4420)->assertJsonPath('venta.numero_pedido', 27);
});

it('se resuelve una vez, con persona y nota, y la venta no cambia', function () {
    $venta = Tenancy::ejecutarComo($this->a->id, fn () => Cuenta::cobrada($this->a->localId, '2026-12-10', '2026-12-10 20:00+00', ['total_cent' => 4420])->id);
    $foto = fn () => Tenancy::ejecutarComo($this->a->id, fn () => (array) DB::table('venta')->where('id', $venta)->sole());
    $antes = $foto();
    $id = porRevisar('calculo_difiere', ['diferencias' => ['total']], 'venta', $venta);

    revisar('POST', "revisiones/$id/resolucion", ['nota' => '  '])->assertUnprocessable()->assertJsonStructure(['campos' => ['nota']]);
    revisar('POST', "revisiones/$id/resolucion", ['nota' => 'Era un redondeo'], 'Sara')->assertOk()->assertJson(['resuelto_por' => 'Sara', 'nota' => 'Era un redondeo']);
    revisar('POST', "revisiones/$id/resolucion", ['nota' => 'Otra'])->assertConflict();
    expect($foto())->toBe($antes)
        ->and(Tenancy::ejecutarComo($this->a->id, fn () => DB::table('auditoria')->where('accion', 'revision.resolver')->count()))->toBe(1);
});

it('filtra por estado y local, y cuenta lo pendiente', function () {
    $una = porRevisar('reloj_desfasado', ['desfase_ms' => 700000]);
    $otra = porRevisar('calculo_difiere', [], localId: $this->surco);
    revisar('POST', "revisiones/$una/resolucion", ['nota' => 'Listo'])->assertOk();

    revisar('GET', 'revisiones?estado=pendiente')->assertJsonPath('datos.*.id', [$otra]);
    revisar('GET', 'revisiones?estado=resuelta')->assertJsonPath('datos.*.id', [$una]);
    revisar('GET', "revisiones?local_id={$this->surco}")->assertJsonPath('datos.*.local', ['Surco']);
    revisar('GET', 'reportes/revisiones')->assertExactJson(['pendientes' => 1, 'por_tipo' => ['calculo_difiere' => 1]]);
    revisar('GET', 'avisos')->assertJsonFragment(['tipo' => 'venta_por_revisar', 'local' => 'Surco', 'cantidad' => 1]);
});

it('filtra por motivo, caja y fecha, también sin elegir local', function () {
    $venta = Tenancy::ejecutarComo($this->a->id, fn () => Cuenta::cobrada($this->a->localId, '2026-12-10', '2026-12-10 20:00+00', ['caja_id' => $this->a->cajaId])->id);
    $una = porRevisar('calculo_difiere', [], 'venta', $venta);
    $otra = porRevisar('reloj_desfasado', ['desfase_ms' => 700000]);
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('bandeja_revision')->where('id', $una)->update(['creado_en' => '2026-12-11 06:00:00+00']));
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('bandeja_revision')->where('id', $otra)->update(['creado_en' => '2026-12-11 12:00:00+00']));

    revisar('GET', "revisiones?caja_id={$this->a->cajaId}")->assertOk()->assertJsonPath('datos.*.id', [$una]);
    revisar('GET', 'revisiones?tipo=reloj_desfasado')->assertJsonPath('datos.*.id', [$otra]);
    foreach (['', "&local_id={$this->a->localId}"] as $local) {
        revisar('GET', "revisiones?desde=2026-12-10&hasta=2026-12-10$local")->assertJsonPath('datos.*.id', [$una]);
        revisar('GET', "revisiones?desde=2026-12-11$local")->assertJsonPath('datos.*.id', [$otra]);
    }
    revisar('GET', 'revisiones?caja_id=x')->assertUnprocessable();
});

it('cada persona revisa solo su local', function () {
    $ajena = porRevisar('calculo_difiere', [], localId: $this->surco);

    revisar('GET', 'revisiones', quien: 'Sara')->assertForbidden();
    revisar('GET', "revisiones?local_id={$this->a->localId}", quien: 'Sara')->assertOk()->assertJsonPath('datos', []);
    revisar('GET', "revisiones/$ajena", quien: 'Sara')->assertForbidden();
    revisar('POST', "revisiones/$ajena/resolucion", ['nota' => 'x'], 'Sara')->assertForbidden();
    revisar('GET', "revisiones?local_id={$this->a->localId}", quien: 'Memo')->assertForbidden();
});
