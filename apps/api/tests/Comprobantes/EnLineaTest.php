<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Domain\Permisos\RolDeFabrica;
use Tests\Acceso\Entrada;
use Tests\Comprobantes\Local;
use Tests\Comprobantes\SunatFalsa;
use Tests\Dispositivos\EquipoDePrueba;

conDosEmpresas();

beforeEach(function () {
    $this->travelTo(now('UTC')->startOfDay()->addDays(5)->setTime(18, 0));
    $this->local = Local::abrir($this->a);
});

const GRAVADA = ['afectacion_igv' => '10', 'tasa_bp' => 1800, 'valor_venta_cent' => 5932, 'igv_cent' => 1068];

function vendida(array $cambios = [], array $linea = GRAVADA): array
{
    $venta = test()->local->equipo->venta(test()->local->turno, $cambios, $linea);
    expect(test()->local->equipo->hacer('venta.registrar', $venta)['resultado'])->toBe('aceptada');

    return $venta;
}

function pedido(array $venta, array $cambios = []): array
{
    return ['local_id' => test()->a->localId, 'venta_id' => $venta['venta_id'], 'tipo' => '03', ...$cambios];
}

it('emite desde la venta con sus mismos importes, su fecha y su propia serie', function () {
    $venta = vendida();
    $this->travel(3)->hours();
    $boleta = $this->local->api('comprobantes', pedido($venta))->assertCreated();

    expect($boleta->json())->toMatchArray([
        'numero' => 'BP01-00000001', 'estado' => 'emitido', 'emitido_en' => $venta['cobrada_en'], 'total_gravado_cent' => 5932, 'total_igv_cent' => 1068, 'importe_total_cent' => 7000,
    ])->and($boleta->json('lineas'))->toHaveCount(1);
});

it('repetir la emisión no crea otro comprobante', function () {
    $venta = vendida();
    $clave = (string) Str::uuid();
    $emitir = fn (string $clave) => test()->withToken(Entrada::token('Ana'))->postJson('v1/comprobantes', pedido($venta), ['Idempotency-Key' => $clave]);
    $primero = $emitir($clave)->assertCreated()->json('id');

    expect($emitir($clave)->json('id'))->toBe($primero);
    $emitir((string) Str::uuid())->assertConflict()->assertJson(['codigo' => 'comprobante_ya_emitido', 'comprobante' => ['id' => $primero]]);
    expect($this->local->dentro(fn () => DB::table('comprobante')->count()))->toBe(1);
});

it('una venta anterior emitida después usa otra serie para que la fecha no retroceda', function () {
    $antigua = vendida();
    $this->travel(1)->hours();
    $reciente = vendida();

    expect($this->local->api('comprobantes', pedido($reciente))->json('numero'))->toBe('BP01-00000001')
        ->and($this->local->api('comprobantes', pedido($antigua))->json('numero'))->toBe('BP02-00000001')
        ->and($this->local->api('comprobantes', pedido(vendida()))->json('numero'))->toBe('BP02-00000002');
});

it('la factura exige un RUC correcto', function (array $cliente, string $campo) {
    $this->local->api('comprobantes', pedido(vendida(), ['tipo' => '01', 'cliente' => $cliente]))->assertUnprocessable()->assertJsonPath('campos', fn (array $campos) => array_keys($campos) === [$campo]);
})->with([
    'documento de identidad' => [['tipo_doc' => '1', 'num_doc' => '45678912', 'nombre' => 'Rosa'], 'cliente.tipo_doc'],
    'cifra de control' => [['tipo_doc' => '6', 'num_doc' => '20131312956', 'nombre' => 'Cliente S.A.'], 'cliente.num_doc'],
]);

it('no emite una venta anulada, ajena ni sin permiso', function () {
    $venta = vendida();
    Entrada::persona($this->a->id, 'Memo', RolDeFabrica::Mozo, $this->a->localId);
    EquipoDePrueba::enElPanel('Memo', 'comprobantes', pedido($venta))->assertForbidden();
    $ajena = Local::abrir($this->b, 'Beto');
    $ajena->api('comprobantes', ['local_id' => $this->b->localId, 'venta_id' => $venta['venta_id'], 'tipo' => '03'])->assertUnprocessable();
    $this->local->dentro(fn () => DB::table('venta')->where('id', $venta['venta_id'])->update(['estado' => 'anulada', 'anulado_en' => now(), 'anulado_por' => $this->local->equipo->personaId, 'anulado_motivo' => 'Prueba']));

    $this->local->api('comprobantes', pedido($venta))->assertConflict()->assertJson(['codigo' => 'venta_sin_cobrar']);
});

it('la devolución por plato nunca pasa del total y la última cierra al céntimo', function () {
    $id = $this->local->api('comprobantes', pedido(vendida(linea: [...GRAVADA, 'cantidad_mil' => 3000, 'precio_unit_cent' => 2333, 'total_cent' => 6999, 'valor_venta_cent' => 5931])))->assertCreated()->json('id');
    $devolver = fn (int $cantidad) => $this->local->api("comprobantes/$id/nota-credito", ['motivo_codigo' => '07', 'motivo' => 'Plato devuelto', 'lineas' => [['orden' => 1, 'cantidad_mil' => $cantidad]]]);

    $primera = $devolver(1000)->assertCreated()->json();
    expect($primera['numero'])->toBe('BN01-00000001')->and($primera['importe_total_cent'])->toBe(2333)->and($primera['modifica']['id'])->toBe($id);
    $devolver(1000)->assertConflict()->assertJson(['codigo' => 'nota_ya_emitida', 'comprobante' => ['id' => $primera['id']]]);
    $devolver(2500)->assertUnprocessable();
    $resto = $this->local->api("comprobantes/$id/nota-credito", ['motivo_codigo' => '06', 'motivo' => 'Se devolvió todo'])->assertCreated()->json();

    expect($resto['importe_total_cent'])->toBe(4666)
        ->and($primera['total_igv_cent'] + $resto['total_igv_cent'])->toBe(1068)
        ->and($primera['total_gravado_cent'] + $resto['total_gravado_cent'])->toBe(5931);
    $this->local->api("comprobantes/$id/nota-credito", ['motivo_codigo' => '01', 'motivo' => 'Otra vez'])->assertConflict();
});

it('cambia la boleta a factura con una nota y sin tocar la venta', function () {
    $boleta = $this->local->vender();
    $ventaId = $this->local->fila($boleta)->venta_id;
    $datos = ['ruc' => '20131312955', 'razon_social' => 'Cliente S.A.', 'direccion' => 'Jr. Uno 1'];
    $respuesta = $this->local->api("ventas/$ventaId/boleta-a-factura", $datos)->assertCreated();

    expect($respuesta->json('nota_credito'))->toMatchArray(['numero' => 'BN01-00000001', 'importe_total_cent' => 7000])
        ->and($respuesta->json('factura'))->toMatchArray(['numero' => 'FP01-00000001', 'cliente_num_doc' => '20131312955', 'importe_total_cent' => 7000])
        ->and($respuesta->json('factura.reemplaza_a.id'))->toBe($boleta);
    $this->local->api("ventas/$ventaId/boleta-a-factura", $datos)->assertConflict()->assertJson(['codigo' => 'venta_con_factura']);
    expect($this->local->dentro(fn () => DB::table('comprobante')->count()))->toBe(3);
});

it('no cambia la boleta con el turno cerrado, otra tasa o un RUC falso', function () {
    $ventaId = $this->local->fila($this->local->vender())->venta_id;
    $ruta = "ventas/$ventaId/boleta-a-factura";
    $this->local->api($ruta, ['ruc' => '20131312956', 'razon_social' => 'X'])->assertUnprocessable();
    $this->local->dentro(fn () => DB::table('turno_caja')->update(['estado' => 'cerrado_local', 'cerrado_en' => now(), 'cerrado_por' => $this->local->equipo->personaId]));

    $this->local->api($ruta, ['ruc' => '20131312955', 'razon_social' => 'X'])->assertConflict()->assertJson(['codigo' => 'turno_cerrado']);
});

it('la baja de una factura espera a que esté aceptada y luego se comunica', function () {
    $sunat = SunatFalsa::encender();
    $this->local->conCertificado();
    $id = $this->local->vender('01');
    $this->local->api("comprobantes/$id/baja", ['motivo' => 'Se emitió por error'])->assertCreated();
    $this->local->api("comprobantes/$id/baja", ['motivo' => 'Se emitió por error'])->assertConflict()->assertJson(['codigo' => 'baja_ya_pedida']);
    foreach ([0, 2, 2, 2] as $minutos) {
        $this->travel($minutos)->minutes();
        Local::enviar();
    }

    expect($sunat->archivos())->toBe(['20111111111-01-F001-1', '20111111111-RA-'.now('America/Lima')->format('Ymd').'-1'])
        ->and($this->local->ver($id))->toMatchArray(['estado' => 'baja'])->and($this->local->ver($id)['baja'])->toMatchArray(['estado' => 'aceptada', 'motivo' => 'Se emitió por error']);
});

it('la baja de una boleta va en un resumen', function () {
    $sunat = SunatFalsa::encender();
    $this->local->conCertificado();
    $id = $this->local->vender();
    $this->travel(1)->days();
    foreach ([0, 2, 2] as $minutos) {
        $this->travel($minutos)->minutes();
        Local::enviar();
    }
    expect($this->local->fila($id)->estado)->toBe('aceptado');
    $this->local->api("comprobantes/$id/baja", ['motivo' => 'Se emitió por error'])->assertCreated();
    foreach ([1, 2, 2] as $minutos) {
        $this->travel($minutos)->minutes();
        Local::enviar();
    }

    expect($this->local->fila($id)->estado)->toBe('baja')->and($sunat->archivos())->toHaveCount(2)
        ->and($sunat->recibidos[1][1])->toContain('<cbc:ConditionCode>3</cbc:ConditionCode>');
});

it('pasado el plazo la baja no se pide', function () {
    $id = $this->local->vender('01');
    $this->travel(8)->days();

    $this->local->api("comprobantes/$id/baja", ['motivo' => 'Se emitió por error'])->assertConflict()->assertJson(['codigo' => 'baja_fuera_de_plazo']);
    expect($this->local->ver($id)['puede'])->toMatchArray(['baja' => false, 'nota' => true]);
});

it('la caja guarda la nota que hizo sin conexión y la factura que reemplaza a la boleta', function () {
    $boleta = $this->local->vender();
    $nota = $this->local->nota($boleta, 'BC01');
    $equipo = $this->local->equipo;
    $operacion = $equipo->operacion('nota_credito.emitir', $nota);
    $factura = [...$equipo->comprobante(['venta_id' => $this->local->fila($boleta)->venta_id, 'cobrada_en' => now('UTC')->toIso8601ZuluString()], 'F001', $this->local->siguiente('F001'), ['tipo' => '01', 'cliente' => Local::CLIENTE]), 'reemplaza_a' => $boleta];

    expect($equipo->hacer('comprobante.emitir', $factura))->toMatchArray(['resultado' => 'rechazada', 'motivo' => 'comprobante_no_encontrado']);
    foreach ([1, 2] as $vez) {
        expect($equipo->subir([$operacion])->json('resultados.0.resultado'))->not->toBe('rechazada');
    }
    expect($equipo->hacer('comprobante.emitir', $factura)['resultado'])->toBe('aceptada')
        ->and($this->local->fila($nota['nota_id']))->toMatchObject(['tipo' => '07', 'modifica_id' => $boleta, 'importe_total_cent' => 7000, 'serie' => 'BC01', 'correlativo' => 1])
        ->and($this->local->dentro(fn () => DB::table('bandeja_revision')->where('tipo', '<>', 'rechazo_sync')->get(['tipo', 'detalle'])->toJson()))->toBe('[]')
        ->and($equipo->hacer('nota_credito.emitir', $this->local->nota($boleta, 'BC01')))->toMatchArray(['resultado' => 'rechazada', 'motivo' => 'nota_ya_emitida']);
});

it('rechaza la nota con otro importe, otra serie o de un comprobante ajeno', function (array $cambios, string $motivo) {
    $boleta = $this->local->vender();
    if (isset($cambios['comprobante_id'])) {
        $cambios['comprobante_id'] = Local::abrir($this->b, 'Beto')->vender();
    }

    expect($this->local->equipo->hacer('nota_credito.emitir', [...$this->local->nota($boleta, 'BC01'), ...$cambios]))->toMatchArray(['resultado' => 'rechazada', 'motivo' => $motivo]);
})->with([
    'importe' => [['importe_total_cent' => 6999], 'datos_invalidos'],
    'serie de facturas' => [['serie' => 'FC01'], 'serie_ajena'],
    'serie del panel' => [['serie' => 'BN01'], 'serie_ajena'],
    'otra empresa' => [['comprobante_id' => 'ajeno'], 'comprobante_no_encontrado'],
]);

it('la nota de quien no tiene permiso se guarda y queda por revisar', function () {
    $boleta = $this->local->vender();
    $mozo = Entrada::persona($this->a->id, 'Memo', RolDeFabrica::Mozo, $this->a->localId);

    expect($this->local->equipo->hacer('nota_credito.emitir', $this->local->nota($boleta, 'BC01'), ['usuario_id' => $mozo])['resultado'])->toBe('aceptada')
        ->and($this->local->dentro(fn () => DB::table('bandeja_revision')->count()))->toBe(1);
});
