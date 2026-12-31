<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Carta\Agotado;
use Pos\Infrastructure\Permisos\Local;
use Tests\Acceso\Entrada;
use Tests\Canales\Servidor\CanalesDePrueba;
use Tests\Dispositivos\EquipoDePrueba;

conDosEmpresas();
beforeEach(function () {
    $this->travelTo(now('America/Lima')->setTime(13, 0));
    $this->ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $this->a = CanalesDePrueba::abrir($this->a);
    $this->b = CanalesDePrueba::abrir($this->b);
    CanalesDePrueba::abrirTurno($this->a, $this->ana);
    $this->mesa = CanalesDePrueba::codigo($this->a, 'mesa');
    $this->local = CanalesDePrueba::codigo($this->a, 'local');
});

function delLocal(string $columna, mixed $valor): void
{
    Tenancy::ejecutarComo(test()->a->id, fn () => Local::query()->whereKey(test()->a->localId)->update([$columna => $valor]));
}

function guardadosEnLinea(): int
{
    return Tenancy::ejecutarComo(test()->a->id, fn () => DB::table('pedido_en_linea')->count());
}

function pedir(string $canal, array $cambios = [], ?string $clave = null): TestResponse
{
    $codigo = $canal === 'qr_mesa' ? test()->mesa : ($canal === 'kiosco' ? CanalesDePrueba::codigo(test()->a, 'autopedido') : test()->local);

    return CanalesDePrueba::enviar("enlaces/$codigo/pedidos", CanalesDePrueba::pedido(test()->a, $canal, $cambios), $clave);
}

function enElLocal(string $metodo, string $ruta, array $datos = [], string $quien = 'Ana'): TestResponse
{
    return test()->withToken(Entrada::token($quien))->json($metodo, "v1/$ruta", $datos, ['Idempotency-Key' => (string) Str::uuid()]);
}

function idDelPedido(TestResponse $respuesta): string
{
    return Tenancy::ejecutarComo(test()->a->id, fn () => DB::table('pedido_en_linea')->where('seguimiento', $respuesta->json('seguimiento'))->value('id'));
}

it('muestra la carta con el precio de cada canal, sin costos ni agotados', function () {
    CanalesDePrueba::leer("enlaces/$this->mesa/carta")->assertOk()->assertJsonPath('platos.0.precio_cent', 3500)->assertJsonPath('platos.0.alergenos', null);
    $carta = CanalesDePrueba::leer("enlaces/$this->local/carta?canal=delivery")->assertOk()->assertJsonPath('platos.0.precio_cent', 4000);
    expect($carta->getContent())->not->toContain('costo')->not->toContain('receta');

    CanalesDePrueba::leer("enlaces/$this->local/carta?canal=para_llevar")->assertOk()->assertJsonCount(0, 'platos');
    Tenancy::ejecutarComo($this->a->id, fn () => Agotado::query()->create(['local_id' => $this->a->localId, 'producto_id' => $this->a->productoId]));
    CanalesDePrueba::leer("enlaces/$this->mesa/carta")->assertOk()->assertJsonCount(0, 'platos');
});

it('recibe el pedido de la mesa marcado por su origen y espera al mozo', function () {
    $respuesta = pedir('qr_mesa')->assertCreated()->assertJson(['codigo' => 'M1', 'estado' => 'por_confirmar']);

    enElLocal('GET', "pedidos-en-linea?local_id={$this->a->localId}&abiertos=1")->assertOk()->assertJsonCount(1, 'datos')
        ->assertJsonPath('datos.0.canal', 'qr_mesa')->assertJsonPath('datos.0.mesa', 1)->assertJsonPath('datos.0.lineas.0.opciones.0.nombre', 'A punto')
        ->assertJsonPath('datos.0.lineas.0.tasa_bp', 1800)->assertJsonPath('datos.0.total_cent', 7000);
    CanalesDePrueba::leer('pedidos/'.$respuesta->json('seguimiento'))->assertOk()->assertJson(['estado' => 'por_confirmar', 'puede_cancelar' => true]);
});

it('entra directo si el local no pide que el mozo confirme', function () {
    delLocal('confirma_mozo', false);
    pedir('qr_mesa')->assertCreated()->assertJson(['estado' => 'recibido']);
});

it('calcula otra vez los precios y avisa si el total cambió', function () {
    pedir('qr_mesa', ['total_cent' => 100])->assertConflict()->assertJson(['codigo' => 'precio_cambio', 'total_cent' => 7000]);
    expect(guardadosEnLinea())->toBe(0);

    $cocido = CanalesDePrueba::opcion($this->a, 'Bien cocido');
    pedir('qr_mesa', ['lineas' => [['producto_id' => $this->a->productoId, 'cantidad' => 1, 'opciones' => [$cocido], 'precio_unit_cent' => 1]], 'total_cent' => 3750])->assertCreated();
});

it('suma el envío de la zona y las bolsas aparte', function () {
    $bolsa = (int) Tenancy::ejecutarComo($this->a->id, fn () => DB::table('tasa_impuesto')->where('regimen', 'icbper')->where('vigente_desde', '<=', now()->toDateString())->orderByDesc('vigente_desde')->value('monto_unidad_cent'));
    $id = idDelPedido(pedir('delivery', ['bolsas' => 1, 'total_cent' => 8700 + $bolsa])->assertCreated()->assertJson(['codigo' => 'D1']));

    enElLocal('GET', "pedidos-en-linea/$id")->assertOk()->assertJson([
        'consumo_cent' => 8000, 'envio_cent' => 700, 'icbper_cent' => $bolsa, 'zona_nombre' => 'Miraflores', 'forma_de_pago' => 'al_recibir',
    ]);
});

it('no repite el pedido si llega dos veces', function () {
    $clave = (string) Str::uuid();
    $primero = pedir('qr_mesa', [], $clave)->assertCreated();
    $segundo = pedir('qr_mesa', [], $clave)->assertCreated();

    expect($segundo->json())->toBe($primero->json())->and(guardadosEnLinea())->toBe(1);
    pedir('qr_mesa', ['nota' => 'Otra cosa'], $clave)->assertUnprocessable()->assertJson(['codigo' => 'clave_reutilizada']);
    CanalesDePrueba::enviar("enlaces/$this->mesa/pedidos", CanalesDePrueba::pedido($this->a, 'qr_mesa'), 'sin-clave')->assertBadRequest();
});

it('rechaza', function (string $canal, Closure $cambios, int $estado, string $codigo) {
    pedir($canal, $cambios->call($this))->assertStatus($estado)->assertJson(['codigo' => $codigo]);
    expect(guardadosEnLinea())->toBe(0);
})->with([
    'un plato de otra empresa' => ['qr_mesa', fn () => ['lineas' => [['producto_id' => $this->b->productoId, 'cantidad' => 1]]], 409, 'plato_no_disponible'],
    'una opción de otra empresa' => ['qr_mesa', fn () => ['lineas' => [['producto_id' => $this->a->productoId, 'cantidad' => 1, 'opciones' => [CanalesDePrueba::opcion($this->b)]]]], 422, 'datos_invalidos'],
    'sin la opción obligatoria' => ['qr_mesa', fn () => ['lineas' => [['producto_id' => $this->a->productoId, 'cantidad' => 1]]], 422, 'datos_invalidos'],
    'una zona de otra empresa' => ['delivery', fn () => ['zona_id' => $this->b->zonaId], 422, 'datos_invalidos'],
    'delivery sin dirección' => ['delivery', fn () => ['direccion' => null], 422, 'datos_invalidos'],
    'delivery desde el código de la mesa' => ['qr_mesa', fn () => ['canal' => 'delivery', 'nombre' => 'Rosa', 'telefono' => '999888777', 'zona_id' => $this->a->zonaId, 'direccion' => 'Av. 1'], 409, 'canal_apagado'],
    'cantidad negativa' => ['qr_mesa', fn () => ['lineas' => [['producto_id' => $this->a->productoId, 'cantidad' => -1]]], 422, 'datos_invalidos'],
    'un pedido vacío' => ['qr_mesa', fn () => ['lineas' => []], 422, 'datos_invalidos'],
]);

it('no recibe pedidos con el canal apagado, sin turno abierto o en solo lectura', function () {
    delLocal('pide_en_mesa', false);
    pedir('qr_mesa')->assertConflict()->assertJson(['codigo' => 'canal_apagado']);
    delLocal('pide_en_mesa', true);
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('turno_caja')->update(['estado' => 'cerrado']));
    pedir('qr_mesa')->assertConflict()->assertJson(['codigo' => 'no_recibe_pedidos']);
    CanalesDePrueba::leer("enlaces/$this->mesa")->assertOk()->assertJson(['recibe_pedidos' => false]);
});

it('respeta el mínimo del reparto y el tope de pedidos sin confirmar', function () {
    delLocal('delivery_minimo_cent', 9000);
    pedir('delivery')->assertConflict()->assertJson(['codigo' => 'bajo_el_minimo', 'minimo_cent' => 9000]);
    config(['canales.pedidos_por_confirmar_por_mesa' => 1]);
    pedir('qr_mesa')->assertCreated();
    pedir('qr_mesa')->assertConflict()->assertJson(['codigo' => 'demasiados_por_confirmar']);
});

it('lleva el delivery hasta la entrega con su repartidor y su venta', function () {
    $respuesta = pedir('delivery');
    $id = idDelPedido($respuesta);
    $pasar = fn (string $estado, array $mas = []) => enElLocal('POST', "pedidos-en-linea/$id/estado", ['estado' => $estado, ...$mas]);

    $pasar('listo')->assertConflict()->assertJson(['codigo' => 'cambio_de_pedido_no_permitido']);
    $pasar('recibido')->assertOk();
    CanalesDePrueba::enviar('pedidos/'.$respuesta->json('seguimiento').'/cancelacion')->assertConflict();
    $pasar('listo')->assertOk();
    $pasar('en_camino')->assertConflict()->assertJson(['codigo' => 'falta_repartidor']);
    enElLocal('GET', "pedidos-en-linea/repartidores?local_id={$this->a->localId}")->assertOk()->assertJsonPath('datos.0.nombre', 'Ana');
    enElLocal('POST', "pedidos-en-linea/$id/repartidor", ['repartidor_id' => $this->ana])->assertOk()->assertJson(['repartidor' => 'Ana']);
    $pasar('en_camino')->assertOk();

    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('venta')->where('id', $this->a->ventaId)->update(['estado' => 'cobrada']));
    enElLocal('POST', "pedidos-en-linea/$id/venta", ['venta_id' => $this->b->ventaId])->assertConflict()->assertJson(['codigo' => 'venta_no_corresponde']);
    enElLocal('POST', "pedidos-en-linea/$id/venta", ['venta_id' => $this->a->ventaId])->assertOk()->assertJson(['venta_id' => $this->a->ventaId]);
    $pasar('entregado')->assertOk();

    expect(Tenancy::ejecutarComo($this->a->id, fn () => (array) DB::table('pedido_delivery')->first(['id', 'estado', 'repartidor_id'])))
        ->toBe(['id' => $id, 'estado' => 'entregado', 'repartidor_id' => $this->ana]);
});

it('el POS ve y mueve los pedidos de su local con el token del equipo', function () {
    $id = idDelPedido(pedir('qr_mesa'));
    $token = EquipoDePrueba::tokenDelActivo($this->a);
    $cabeceras = ['X-Usuario-Id' => (string) $this->ana, 'Idempotency-Key' => (string) Str::uuid()];

    $this->withToken($token)->getJson("v1/pedidos-en-linea?local_id={$this->a->localId}&abiertos=1", $cabeceras)->assertOk()->assertJsonPath('datos.0.id', $id);
    $this->withToken($token)->postJson("v1/pedidos-en-linea/$id/estado", ['estado' => 'rechazado'], $cabeceras)->assertUnprocessable();
    $this->withToken($token)->postJson("v1/pedidos-en-linea/$id/estado", ['estado' => 'rechazado', 'motivo' => 'Cocina cerrada'], $cabeceras)->assertOk();
});

it('el autopedido espera el cobro en caja y sale en la pantalla de listos', function () {
    $listos = CanalesDePrueba::codigo($this->a, 'listos');
    $respuesta = pedir('kiosco')->assertCreated()->assertJson(['codigo' => 'K1', 'estado' => 'por_confirmar']);
    CanalesDePrueba::leer("enlaces/$listos/listos")->assertExactJson(['preparando' => [], 'listos' => []]);
    $id = idDelPedido($respuesta);
    enElLocal('POST', "pedidos-en-linea/$id/estado", ['estado' => 'recibido'])->assertOk();
    CanalesDePrueba::leer("enlaces/$listos/listos")->assertExactJson(['preparando' => ['K1'], 'listos' => []]);
    enElLocal('POST', "pedidos-en-linea/$id/estado", ['estado' => 'listo'])->assertOk();
    CanalesDePrueba::leer("enlaces/$listos/listos")->assertExactJson(['preparando' => [], 'listos' => ['K1']]);
});

it('el seguimiento no muestra el contacto ni la dirección', function () {
    $seguimiento = pedir('delivery')->json('seguimiento');
    $contenido = CanalesDePrueba::leer("pedidos/$seguimiento")->assertOk()->getContent();

    expect($contenido)->not->toContain('999888777')->not->toContain('Larco')->not->toContain('Rosa')
        ->and($seguimiento)->toMatch('/^\d+-[0-9a-f]{48}$/');
    CanalesDePrueba::enviar("pedidos/$seguimiento/cancelacion")->assertOk()->assertJson(['estado' => 'cancelado', 'puede_cancelar' => false]);
});

it('borra los datos de quien pide que lo eliminen', function () {
    pedir('delivery')->assertCreated();
    CanalesDePrueba::enviar("enlaces/$this->local/fila", ['nombre' => 'Rosa', 'personas' => 2, 'telefono' => '999888777'])->assertCreated();
    $cliente = enElLocal('POST', 'clientes', ['nombre' => 'Rosa', 'telefono' => '999888777'])->assertCreated()->json('id');
    enElLocal('POST', "clientes/$cliente/anonimizacion")->assertNoContent();

    $quedo = Tenancy::ejecutarComo($this->a->id, fn () => json_encode([DB::table('pedido_en_linea')->get(), DB::table('fila_virtual')->get()]));
    expect($quedo)->not->toContain('999888777')->not->toContain('Rosa')->not->toContain('Larco')->not->toContain('Puerta azul');
});

it('filtra los pedidos por fecha, estado, canal, zona y repartidor', function () {
    $delivery = idDelPedido(pedir('delivery'));
    $mesa = idDelPedido(pedir('qr_mesa'));
    enElLocal('POST', "pedidos-en-linea/$delivery/estado", ['estado' => 'recibido'])->assertOk();
    enElLocal('POST', "pedidos-en-linea/$delivery/repartidor", ['repartidor_id' => $this->ana])->assertOk();
    $ver = fn (string $filtro): array => enElLocal('GET', "pedidos-en-linea?local_id={$this->a->localId}&$filtro")->assertOk()->json('datos.*.id');
    [$ayer, $manana] = [now()->subDays(2)->toDateString(), now()->addDay()->toDateString()];

    expect($ver("desde=$ayer&hasta=$manana"))->toHaveCount(2)->and($ver("desde=$ayer"))->toHaveCount(2)
        ->and($ver("hasta=$ayer"))->toBe([])->and($ver('desde=2020-01-01&hasta=2020-01-31'))->toBe([])
        ->and($ver('estado=por_confirmar'))->toBe([$mesa])->and($ver('canal=qr_mesa'))->toBe([$mesa])
        ->and($ver("zona_id={$this->a->zonaId}"))->toBe([$delivery])->and($ver("repartidor_id=$this->ana"))->toBe([$delivery])
        ->and($ver("zona_id={$this->a->zonaId}&estado=por_confirmar"))->toBe([])->and($ver("zona_id={$this->b->zonaId}"))->toBe([]);
    enElLocal('GET', "pedidos-en-linea?local_id={$this->a->localId}&desde=$manana&hasta=$ayer")->assertUnprocessable();
    enElLocal('GET', "pedidos-en-linea?local_id={$this->a->localId}&zona_id=x")->assertUnprocessable();
});

it('filtra las zonas activas y archivadas', function () {
    $ver = fn (string $activa): array => enElLocal('GET', "zonas-reparto?local_id={$this->a->localId}&activa=$activa")->assertOk()->json('datos.*.id');
    expect($ver('true'))->toBe([$this->a->zonaId])->and($ver('false'))->toBe([]);
    enElLocal('POST', "zonas-reparto/{$this->a->zonaId}/baja", ['motivo' => 'Ya no llega'])->assertNoContent();
    expect($ver('true'))->toBe([])->and($ver('false'))->toBe([$this->a->zonaId]);
});
