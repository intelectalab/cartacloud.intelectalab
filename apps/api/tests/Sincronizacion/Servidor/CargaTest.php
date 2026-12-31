<?php

use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Domain\Costeo\Ingrediente;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Caja\TurnoDeCaja;
use Pos\Infrastructure\Caja\TurnosGuardados;
use Tests\Acceso\Entrada;
use Tests\Costeo\Servidor\Cocina;
use Tests\Dispositivos\EquipoDePrueba;

conDosEmpresas();

beforeEach(function () {
    $this->ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $this->memo = Entrada::persona($this->a->id, 'Memo', RolDeFabrica::Mozo, $this->a->localId);
    $this->beto = Entrada::persona($this->b->id, 'Beto', RolDeFabrica::Dueno);
    $this->equipo = EquipoDePrueba::registrar($this->a, 'Ana', $this->ana);
});

function comoA(Closure $accion): mixed
{
    return Tenancy::ejecutarComo(test()->a->id, $accion);
}

function cuantas(string $tabla, array $donde = []): int
{
    return comoA(fn () => DB::table($tabla)->where($donde)->count());
}

function tiposPorRevisar(): array
{
    return comoA(fn () => DB::table('bandeja_revision')->orderBy('id')->pluck('tipo')->all());
}

function esperadoEnEfectivo(string $turnoId): int
{
    return comoA(fn () => app(TurnosGuardados::class)->esperado(TurnoDeCaja::query()->findOrFail($turnoId))['efectivo']);
}

it('sube una venta y repetirla no la duplica', function () {
    $turno = $this->equipo->abrirTurno();
    $venta = $this->equipo->operacion('venta.registrar', $this->equipo->venta($turno));
    $primera = $this->equipo->subir([$venta])->assertOk()->assertJson(['equipo' => 'activo'])->json('resultados.0');
    $segunda = $this->equipo->subir([$venta])->json('resultados.0');

    expect($primera)->toMatchArray(['resultado' => 'aceptada'])->and($primera['respuesta']['verificacion'])->toBe('coincide')
        ->and($segunda)->toEqual([...$primera, 'resultado' => 'repetida'])
        ->and(cuantas('venta', ['turno_id' => $turno]))->toBe(1)
        ->and(cuantas('venta_detalle'))->toBe(1)->and(cuantas('venta_pago'))->toBe(1)->and(tiposPorRevisar())->toBe([]);
    $guardada = comoA(fn () => DB::table('venta')->where('turno_id', $turno)->sole());
    expect([$guardada->total_cent, $guardada->venta_neta_cent, $guardada->estado, $guardada->caja_id, $guardada->dispositivo_id, $guardada->cajero_id])
        ->toBe([7000, 7000, 'cobrada', $this->a->cajaId, $this->equipo->id, $this->ana]);
});

it('rechaza un identificador repetido con otros datos u otra persona', function () {
    $turno = $this->equipo->abrirTurno();
    $venta = $this->equipo->operacion('venta.registrar', $this->equipo->venta($turno));
    $this->equipo->subir([$venta]);
    foreach ([['datos' => $this->equipo->venta($turno)], ['usuario_id' => $this->memo]] as $cambio) {
        expect($this->equipo->subir([[...$venta, ...$cambio]])->json('resultados.0'))->toMatchArray(['resultado' => 'rechazada', 'motivo' => 'operacion_reutilizada']);
    }
    expect(cuantas('venta', ['turno_id' => $turno]))->toBe(1)->and(tiposPorRevisar())->toBe(['rechazo_sync']);
});

it('la misma venta con otro identificador de operación tampoco se duplica', function () {
    $turno = $this->equipo->abrirTurno();
    $venta = $this->equipo->venta($turno);
    $this->equipo->hacer('venta.registrar', $venta);
    expect($this->equipo->hacer('venta.registrar', $venta)['motivo'])->toBe('ya_registrado')->and(cuantas('venta', ['turno_id' => $turno]))->toBe(1);
});

it('un rechazo se repite igual y no detiene a las demás', function () {
    $turno = $this->equipo->abrirTurno();
    $mala = $this->equipo->operacion('venta.registrar', [...$this->equipo->venta($turno), 'lineas' => []]);
    $buena = $this->equipo->operacion('venta.registrar', $this->equipo->venta($turno));
    $rechazo = $this->equipo->subir([$mala, $buena])->assertOk()->json('resultados');
    expect(array_column($rechazo, 'resultado'))->toBe(['rechazada', 'aceptada'])
        ->and($rechazo[0])->toMatchArray(['motivo' => 'datos_invalidos'])->and($rechazo[0]['campos'])->toHaveKey('lineas')
        ->and($this->equipo->subir([$mala])->json('resultados.0'))->toEqual($rechazo[0])
        ->and(tiposPorRevisar())->toBe(['rechazo_sync']);
});

it('respeta de qué depende cada operación', function () {
    $turno = $this->equipo->abrirTurno();
    $mala = $this->equipo->operacion('venta.registrar', ['venta_id' => 'x']);
    $hija = $this->equipo->operacion('venta.registrar', $this->equipo->venta($turno), ['depende_de' => [$mala['operacion_uuid']]]);
    $espera = $this->equipo->operacion('venta.registrar', $this->equipo->venta($turno), ['depende_de' => [(string) Str::uuid()]]);
    $ultima = $this->equipo->operacion('venta.registrar', $this->equipo->venta($turno));
    $resultados = $this->equipo->subir([$mala, $hija, $espera, $ultima])->json('resultados');
    expect(array_column($resultados, 'resultado'))->toBe(['rechazada', 'rechazada', 'pendiente', 'pendiente'])
        ->and($resultados[1]['motivo'])->toBe('dependencia_rechazada')->and($resultados[2]['motivo'])->toBe('dependencia_sin_llegar')
        ->and(cuantas('venta', ['turno_id' => $turno]))->toBe(0)
        ->and($this->equipo->subir([$ultima])->json('resultados.0.resultado'))->toBe('aceptada');
});

it('no procesa nada si el lote está mal formado', function (Closure $lote) {
    $this->equipo->subir($lote->call($this, $this->equipo))->assertUnprocessable();
    expect(cuantas('sincronizacion_log'))->toBe(0);
})->with([
    'secuencia que no crece' => [fn (EquipoDePrueba $e) => array_reverse([$e->operacion('x', []), $e->operacion('x', [])])],
    'identificador repetido' => [fn (EquipoDePrueba $e) => [$una = $e->operacion('x', []), [...$una, 'secuencia_local' => 9]]],
    'sin identificador' => [fn (EquipoDePrueba $e) => [['secuencia_local' => 1]]],
    'más de 200' => [fn (EquipoDePrueba $e) => array_map(fn () => $e->operacion('x', []), range(1, 201))],
]);

it('rechaza lo que no conoce o no puede atribuir', function () {
    $turno = $this->equipo->abrirTurno();
    expect($this->equipo->hacer('propina.repartir', ['x' => 1])['motivo'])->toBe('tipo_no_disponible')
        ->and($this->equipo->hacer('venta.registrar', $this->equipo->venta($turno), ['usuario_id' => $this->beto])['motivo'])->toBe('persona_no_valida')
        ->and($this->equipo->hacer('venta.registrar', $this->equipo->venta((string) Str::uuid()))['motivo'])->toBe('turno_no_encontrado')
        ->and($this->equipo->hacer('venta.registrar', $this->equipo->venta($turno, ['mesa_id' => $this->b->mesaId]))['campos'])->toHaveKey('mesa_id')
        ->and($this->equipo->hacer('venta.registrar', $this->equipo->venta($turno), ['hora_dispositivo' => 'ayer'])['campos'])->toHaveKey('hora_dispositivo')
        ->and($this->equipo->subir([])->assertOk()->json('resultados'))->toBe([]);
});

it('acepta una venta que no cuadra y la deja por revisar', function (array $cambios, array $linea, array $diferencias) {
    comoA(fn () => DB::table('empresa_regimen')->insert(['tenant_id' => $this->a->id, 'regimen' => 'general', 'vigente_desde' => '2026-01-01']));
    $turno = $this->equipo->abrirTurno();
    $respuesta = $this->equipo->hacer('venta.registrar', $this->equipo->venta($turno, $cambios, $linea));
    expect($respuesta['resultado'])->toBe('aceptada')->and($respuesta['respuesta'])->toMatchArray(['verificacion' => 'difiere', 'diferencias' => $diferencias])
        ->and(tiposPorRevisar())->toBe(['calculo_difiere']);
})->with([
    'total' => [['totales' => ['consumo_cent' => 7000, 'descuento_cent' => 0, 'recargo_cent' => 0, 'icbper_cent' => 0, 'propina_cent' => 0, 'total_cent' => 7001]], [], ['total', 'cobro:pagos_no_cuadran']],
    'tasa que no es la de su fecha' => [[], ['afectacion_igv' => '10', 'tasa_bp' => 1050, 'valor_venta_cent' => 6335, 'igv_cent' => 665], ['tasa']],
    'impuesto mal separado' => [[], ['afectacion_igv' => '10', 'tasa_bp' => 1800, 'valor_venta_cent' => 5931, 'igv_cent' => 1069], ['linea:0']],
]);

it('usa la tasa del día en que se cobró, no la del día en que llega', function () {
    comoA(fn () => DB::table('empresa_regimen')->insert(['tenant_id' => $this->a->id, 'regimen' => 'restaurante_mype', 'vigente_desde' => '2026-01-01']));
    $turno = $this->equipo->abrirTurno();
    $vender = fn (string $cobrada, array $linea) => $this->equipo->hacer('venta.registrar', $this->equipo->venta($turno, ['cobrada_en' => $cobrada], ['afectacion_igv' => '10', ...$linea]))['respuesta']['diferencias'];
    $diciembre = ['tasa_bp' => 1050, 'valor_venta_cent' => 6335, 'igv_cent' => 665];
    $enero = ['tasa_bp' => 1500, 'valor_venta_cent' => 6087, 'igv_cent' => 913];
    expect($vender('2027-01-01T04:59:59Z', $diciembre))->toBe([])->and($vender('2027-01-01T05:00:00Z', $enero))->toBe([])
        ->and($vender('2027-01-01T05:00:00Z', $diciembre))->toBe(['tasa']);
});

it('descuenta la receta y copia su costo sin frenar la venta por falta de stock', function () {
    [$pollo, $sal, $plato] = comoA(function () {
        PersonaActual::fijar($this->ana);
        $pollo = Cocina::insumo('Pollo');
        $sal = Cocina::insumo('Sal');
        Cocina::comprar($this->a->localId, $pollo, 500, 1000);
        DB::table('insumo')->where('id', $sal)->update(['modo_descarga' => 'conteo']);
        $plato = Cocina::plato('Pollo', Cocina::categoria('Fondos'), [new Ingrediente($pollo, 100000, 5000), new Ingrediente($sal, 1000, 10000)]);
        PersonaActual::olvidar();

        return [$pollo, $sal, $plato];
    });
    $antes = comoA(fn () => Cocina::saldo($pollo));
    $turno = $this->equipo->abrirTurno();
    $despues = now('UTC')->addMinute()->toIso8601ZuluString();
    $venta = $this->equipo->operacion('venta.registrar', $this->equipo->venta($turno, ['cobrada_en' => $despues], ['producto_id' => $plato]));
    $this->equipo->subir([$venta]);
    $this->equipo->subir([$venta]);

    $linea = comoA(fn () => DB::table('venta_detalle')->sole());
    expect(comoA(fn () => Cocina::saldo($pollo))[0])->toBe($antes[0] - 400000)
        ->and(comoA(fn () => Cocina::saldo($sal))[0])->toBe(0)
        ->and($linea->receta_version_id)->not->toBeNull()->and($linea->costo_unit_mc)->toBeGreaterThan(0)
        ->and(cuantas('movimiento_inventario', ['tipo' => 'venta']))->toBe(1)->and(tiposPorRevisar())->toBe([]);

    foreach ([1, 2] as $vez) {
        expect($this->equipo->hacer('venta.registrar', $this->equipo->venta($turno, ['cobrada_en' => $despues], ['producto_id' => $plato]))['resultado'])->toBe('aceptada');
    }
    expect(comoA(fn () => Cocina::saldo($pollo))[0])->toBe($antes[0] - 1200000)->and(tiposPorRevisar())->toBe(['stock_negativo']);
});

it('anula una venta y el dinero sale del turno que lo devuelve', function () {
    $turno = $this->equipo->abrirTurno();
    $venta = $this->equipo->venta($turno);
    $otra = $this->equipo->venta($turno);
    $this->equipo->hacer('venta.registrar', $venta);
    $this->equipo->hacer('venta.registrar', $otra);
    expect(esperadoEnEfectivo($turno))->toBe(24000);
    $anular = fn (string $ventaId, string $turnoId, array $mas = []) => $this->equipo->hacer('venta.anular', [
        'venta_id' => $ventaId, 'turno_id' => $turnoId, 'motivo' => 'Error al cobrar', 'anulado_en' => now('UTC')->toIso8601ZuluString(), ...$mas,
    ]);
    expect($anular($otra['venta_id'], $turno)['resultado'])->toBe('aceptada')->and(esperadoEnEfectivo($turno))->toBe(17000)
        ->and($anular($otra['venta_id'], $turno)['motivo'])->toBe('venta_ya_anulada')
        ->and($anular((string) Str::uuid(), $turno)['motivo'])->toBe('venta_no_encontrada')
        ->and($anular($this->b->ventaId, $turno)['motivo'])->toBe('venta_no_encontrada');

    expect($this->equipo->hacer('turno.cerrar', cierreCon($turno, 17000)))->toMatchArray(['resultado' => 'aceptada']);
    $nuevo = $this->equipo->abrirTurno();
    expect($anular($venta['venta_id'], $nuevo)['campos'])->toHaveKey('devolucion_id')
        ->and($anular($venta['venta_id'], $nuevo, ['devolucion_id' => (string) Str::uuid()])['resultado'])->toBe('aceptada')
        ->and(esperadoEnEfectivo($turno))->toBe(17000)->and(esperadoEnEfectivo($nuevo))->toBe(3000);
});

function cierreCon(string $turnoId, int $efectivoCent, array $cambios = []): array
{
    $ahora = now('UTC')->toIso8601ZuluString();

    return ['turno_id' => $turnoId, 'cerrado_en' => $ahora, 'declaraciones' => [[
        'id' => (string) Str::uuid(), 'declarado_en' => $ahora, 'declarado_por' => test()->ana,
        'detalle' => array_map(fn (string $forma) => ['forma_pago' => $forma, 'declarado_cent' => $forma === 'efectivo' ? $efectivoCent : 0],
            ['efectivo', 'tarjeta', 'yape', 'plin', 'transferencia', 'tarjeta_regalo']),
        ...$cambios,
    ]]];
}

it('cierra el turno con lo que recibió y marca lo que llegue después', function () {
    $turno = $this->equipo->abrirTurno();
    expect($this->equipo->hacer('turno.abrir', ['turno_id' => (string) Str::uuid(), 'dia_operativo' => now('America/Lima')->toDateString(), 'abierto_en' => now('UTC')->toIso8601ZuluString(), 'fondo_cent' => 0])['motivo'])->toBe('turno_ya_abierto');
    $this->equipo->hacer('venta.registrar', $this->equipo->venta($turno));
    $this->equipo->hacer('caja.movimiento', ['movimiento_id' => (string) Str::uuid(), 'turno_id' => $turno, 'tipo' => 'egreso', 'monto_cent' => 2000, 'causa' => 'Gas', 'ocurrido_en' => now('UTC')->toIso8601ZuluString()]);
    $sinAutorizar = cierreCon($turno, 15000);
    $sinAutorizar['declaraciones'][] = [...$sinAutorizar['declaraciones'][0], 'id' => (string) Str::uuid()];
    expect($this->equipo->hacer('turno.cerrar', $sinAutorizar)['campos'])->toHaveKey('declaraciones.1.autorizacion_id')
        ->and($this->equipo->hacer('turno.cerrar', cierreCon($turno, 15000))['respuesta'])->toMatchArray(['esperado_cent' => 15000, 'diferencia_cent' => 0])
        ->and($this->equipo->hacer('turno.cerrar', cierreCon($turno, 15000))['motivo'])->toBe('turno_ya_cerrado')
        ->and($this->equipo->hacer('venta.registrar', $this->equipo->venta($turno))['resultado'])->toBe('aceptada')
        ->and(array_count_values(tiposPorRevisar()))->toBe(['rechazo_sync' => 3, 'fuera_de_turno' => 1]);
});

it('acepta lo que hizo alguien sin permiso, pero lo señala', function () {
    $turno = $this->equipo->abrirTurno();
    $movimiento = fn (array $mas = []) => ['movimiento_id' => (string) Str::uuid(), 'turno_id' => $turno, 'tipo' => 'egreso', 'monto_cent' => 100, 'causa' => 'Hielo', 'ocurrido_en' => now('UTC')->toIso8601ZuluString(), ...$mas];
    expect($this->equipo->hacer('caja.movimiento', $movimiento(), ['usuario_id' => $this->memo])['resultado'])->toBe('aceptada')->and(tiposPorRevisar())->toBe(['sin_permiso']);

    $autorizacion = (string) Str::uuid();
    $permiso = ['autorizacion_id' => $autorizacion, 'capacidad' => 'caja.movimiento', 'solicitado_por' => $this->memo, 'autorizado_por' => $this->ana, 'objeto_tipo' => 'turno_caja', 'objeto_id' => $turno, 'ocurrido_en' => now('UTC')->toIso8601ZuluString()];
    expect($this->equipo->hacer('autorizacion.registrar', $permiso)['resultado'])->toBe('aceptada')
        ->and($this->equipo->hacer('autorizacion.registrar', $permiso)['resultado'])->toBe('aceptada')
        ->and($this->equipo->hacer('caja.movimiento', $movimiento(['autorizacion_id' => $autorizacion]), ['usuario_id' => $this->memo])['resultado'])->toBe('aceptada')
        ->and(cuantas('autorizacion'))->toBe(1)->and(tiposPorRevisar())->toBe(['sin_permiso']);
});

it('anula un plato ya preparado como merma de servicio', function () {
    $turno = $this->equipo->abrirTurno();
    $venta = $this->equipo->venta($turno);
    $this->equipo->hacer('venta.registrar', $venta);
    $anulacion = ['anulacion_id' => (string) Str::uuid(), 'venta_id' => $venta['venta_id'], 'linea_id' => $venta['lineas'][0]['id'], 'cantidad_mil' => 1000, 'despues_de_enviar' => false, 'ya_preparado' => true, 'causa' => 'calidad', 'ocurrido_en' => now('UTC')->toIso8601ZuluString()];
    expect($this->equipo->hacer('item.anular', [...$anulacion, 'despues_de_enviar' => true])['campos'])->toHaveKey('autorizacion_id')
        ->and($this->equipo->hacer('item.anular', $anulacion)['resultado'])->toBe('aceptada')
        ->and(cuantas('merma', ['clase' => 'servicio', 'item_anulacion_id' => $anulacion['anulacion_id']]))->toBe(1);
});

it('guarda el número que puso la caja y protege la numeración', function () {
    $turno = $this->equipo->abrirTurno();
    $venta = $this->equipo->venta($turno);
    $this->equipo->hacer('venta.registrar', $venta);
    $emitir = fn (string $serie, int $numero, array $cambios = []) => $this->equipo->hacer('comprobante.emitir', $this->equipo->comprobante($venta, $serie, $numero, $cambios));
    expect($emitir('B001', 1)['respuesta']['estado'])->toBe('emitido')->and(tiposPorRevisar())->toBe([])
        ->and($emitir('B001', 1)['motivo'])->toBe('correlativo_repetido')
        ->and($emitir('B009', 1)['motivo'])->toBe('serie_ajena')
        ->and($emitir('B001', 4)['resultado'])->toBe('aceptada')
        ->and($emitir('F001', 1, ['tipo' => '01'])['campos'])->toHaveKey('cliente')
        ->and(array_count_values(tiposPorRevisar()))->toBe(['rechazo_sync' => 3, 'numeracion_irregular' => 1, 'calculo_difiere' => 1])
        ->and(comoA(fn () => DB::table('serie_comprobante')->where('serie', 'B001')->value('ultimo_correlativo_recibido')))->toBe(4)
        ->and(cuantas('comprobante_envio'))->toBe(0);
});

it('un cobro dividido queda por revisar solo mientras sus comprobantes no suman el total', function () {
    $venta = $this->equipo->venta($this->equipo->abrirTurno());
    $this->equipo->hacer('venta.registrar', $venta);
    $emitir = fn (int $numero, int $cent) => $this->equipo->hacer('comprobante.emitir', $this->equipo->comprobante($venta, 'B001', $numero, [
        'importe_total_cent' => $cent, 'total_exonerado_cent' => $cent,
    ]))['resultado'];
    $pendientes = fn (): array => comoA(fn () => DB::table('bandeja_revision')->whereNull('resuelto_en')->pluck('detalle')->map(fn (string $detalle): int => json_decode($detalle, true)['emitido_cent'])->all());

    expect($emitir(1, 3333))->toBe('aceptada')->and($pendientes())->toBe([3333])
        ->and($emitir(2, 3667))->toBe('aceptada')->and($pendientes())->toBe([])
        ->and($emitir(3, 100))->toBe('aceptada')->and($pendientes())->toBe([7100]);
});

it('un equipo revocado sube lo que hizo antes, no lo que haga después', function () {
    $turno = $this->equipo->abrirTurno();
    $this->equipo->descargar();
    $antes = $this->equipo->venta($turno);
    $subidaAntes = $this->equipo->operacion('venta.registrar', $antes);
    $comprobante = $this->equipo->operacion('comprobante.emitir', $this->equipo->comprobante($antes, 'B001', 1));
    EquipoDePrueba::enElPanel('Ana', "cajas/{$this->a->cajaId}/traspaso-forzado", ['motivo' => 'Se perdió la tableta'])->assertOk();
    $despues = $this->equipo->operacion('venta.registrar', $this->equipo->venta($turno), ['hora_dispositivo' => now('UTC')->addHour()->toIso8601ZuluString()]);
    $respuesta = $this->equipo->subir([$subidaAntes, $comprobante, $despues])->assertOk()->assertJson(['equipo' => 'revocado'])->json('resultados');
    expect(array_column($respuesta, 'motivo'))->toBe(['dispositivo_revocado'])->and(array_column($respuesta, 'resultado'))->toBe(['aceptada', 'aceptada', 'rechazada'])->and($respuesta[2]['motivo'])->toBe('dispositivo_revocado')
        ->and(comoA(fn () => DB::table('serie_hueco')->where('desde_correlativo', 2)->count()))->toBe(1);

    $nuevo = EquipoDePrueba::registrar($this->a, 'Ana', $this->ana);
    $venta = $nuevo->venta($turno, ['cobrada_en' => now('UTC')->addMinute()->toIso8601ZuluString()]);
    expect($nuevo->hacer('venta.registrar', $venta)['resultado'])->toBe('aceptada')
        ->and($nuevo->hacer('comprobante.emitir', $nuevo->comprobante($venta, 'B001', 2))['motivo'])->toBe('serie_congelada_reutilizada')
        ->and($nuevo->hacer('comprobante.emitir', $nuevo->comprobante($venta, 'B002', 1))['resultado'])->toBe('aceptada');
});

it('avisa una sola vez que el reloj está mal', function () {
    foreach ([0, 20, 21] as $minutos) {
        $this->equipo->subir([], now('UTC')->addMinutes($minutos)->toIso8601ZuluString())->assertOk();
    }
    expect(tiposPorRevisar())->toBe(['reloj_desfasado']);
});

it('anota en la bitácora lo que pasó en el equipo', function () {
    $anotar = fn (array $datos) => $this->equipo->hacer('bitacora.local', ['ocurrido_en' => now('UTC')->toIso8601ZuluString(), ...$datos]);
    expect($anotar(['accion' => 'pos.entrar'])['resultado'])->toBe('aceptada')
        ->and($anotar(['accion' => 'empresa.borrar'])['motivo'])->toBe('datos_invalidos')
        ->and($anotar(['accion' => 'pos.fallar_pin', 'detalle' => ['pin' => '1234']])['motivo'])->toBe('datos_invalidos');
    $anotado = comoA(fn () => DB::table('auditoria')->where('accion', 'pos.entrar')->sole());
    expect([$anotado->usuario_id, $anotado->dispositivo_id])->toBe([$this->ana, $this->equipo->id]);
});

it('en solo lectura decide el ajuste', function () {
    $turno = $this->equipo->abrirTurno();
    comoA(fn () => DB::table('empresa')->where('id', $this->a->id)->update(['estado_suscripcion' => 'solo_lectura']));
    expect($this->equipo->hacer('venta.registrar', $this->equipo->venta($turno))['resultado'])->toBe('aceptada');
    config(['dispositivos.recibe_en_solo_lectura' => false]);
    expect($this->equipo->hacer('venta.registrar', $this->equipo->venta($turno))['motivo'])->toBe('empresa_solo_lectura');
});
