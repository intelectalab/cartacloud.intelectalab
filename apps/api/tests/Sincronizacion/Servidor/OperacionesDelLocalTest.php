<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Domain\Permisos\RolDeFabrica;
use Tests\Acceso\Entrada;
use Tests\Carta\CartaDePrueba;
use Tests\Dispositivos\EquipoDePrueba;

conDosEmpresas();

beforeEach(function () {
    $this->ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $this->memo = Entrada::persona($this->a->id, 'Memo', RolDeFabrica::Mozo, $this->a->localId);
    $this->beto = Entrada::persona($this->b->id, 'Beto', RolDeFabrica::Dueno);
    $this->carta = CartaDePrueba::crear($this->a);
    $this->cartaDeB = CartaDePrueba::crear($this->b);
    comoLaA(fn () => DB::table('agotado')->update(['hasta' => now()->subDay(), 'desde' => now()->subDays(2)]));
    $this->equipo = EquipoDePrueba::registrar($this->a, 'Ana', $this->ana);
});

function comoLaA(Closure $accion): mixed
{
    return Tenancy::ejecutarComo(test()->a->id, $accion);
}

function filasDe(string $tabla, array $donde = []): int
{
    return comoLaA(fn () => DB::table($tabla)->where($donde)->count());
}

function hace(int $minutos): string
{
    return now('UTC')->subMinutes($minutos)->toIso8601ZuluString('millisecond');
}

function pendientesDeRevisar(): array
{
    return comoLaA(fn () => DB::table('bandeja_revision')->orderBy('id')->pluck('tipo')->all());
}

it('marca y retira un agotado, y un cambio viejo no pisa a uno nuevo', function () {
    $cambiar = fn (bool $agotado, int $minutos, ?int $quien = null) => $this->equipo->hacer('agotado.cambiar', [
        'producto_id' => $this->carta['productoId'], 'agotado' => $agotado, 'ocurrido_en' => hace($minutos),
    ], $quien === null ? [] : ['usuario_id' => $quien]);
    $vigentes = fn () => comoLaA(fn () => DB::table('agotado')->whereNull('hasta')->count());

    expect($cambiar(true, 10)['respuesta'])->toBe(['aplicado' => true])->and($vigentes())->toBe(1)
        ->and($cambiar(true, 9)['respuesta'])->toBe(['aplicado' => false])
        ->and($cambiar(false, 30)['respuesta'])->toBe(['aplicado' => false])->and($vigentes())->toBe(1)
        ->and($cambiar(false, 5)['respuesta'])->toBe(['aplicado' => true])->and($vigentes())->toBe(0)
        ->and($cambiar(true, 7)['respuesta'])->toBe(['aplicado' => false])->and($vigentes())->toBe(0)
        ->and(pendientesDeRevisar())->toBe([]);
    $ajeno = $this->equipo->hacer('agotado.cambiar', ['producto_id' => $this->cartaDeB['productoId'], 'agotado' => true, 'ocurrido_en' => hace(1)]);
    expect($ajeno['campos'])->toHaveKey('producto_id')->and(filasDe('auditoria', ['accion' => 'agotado.marcar']))->toBe(1);
});

it('guarda la entrada de cada persona y la devuelve en la descarga', function () {
    $marca = fn (string $tipo, int $minutos, int $quien) => $this->equipo->hacer('marcacion.registrar',
        ['marcacion_id' => (string) Str::uuid(), 'tipo' => $tipo, 'ocurrido_en' => hace($minutos)], ['usuario_id' => $quien]);
    $marca('entrada', 60, $this->memo);
    $marca('salida', 5, $this->memo);
    $marca('entrada', 30, $this->ana);
    expect($marca('entrada', 1, $this->beto)['motivo'])->toBe('persona_no_valida');

    $ultimas = collect($this->equipo->descargar()->json('entidades.ultima_marca'))->pluck('tipo', 'id')->all();
    expect($ultimas)->toEqual([$this->ana => 'entrada', $this->memo => 'salida'])->and(filasDe('marcacion', ['dispositivo_id' => $this->equipo->id]))->toBe(3);
});

it('una marca con el reloj adelantado se guarda y queda por revisar', function () {
    $this->equipo->hacer('marcacion.registrar', ['marcacion_id' => (string) Str::uuid(), 'tipo' => 'entrada', 'ocurrido_en' => hace(-60)]);
    expect(pendientesDeRevisar())->toBe(['reloj_desfasado']);
});

it('registra un cliente, no lo duplica y lo une a la venta que lo esperaba', function () {
    $datos = ['tipo_doc' => '6', 'num_doc' => '20123456789', 'nombre' => 'Comercial Sol SAC'];
    $registro = $this->equipo->operacion('cliente.registrar', $datos);
    $venta = $this->equipo->venta($this->equipo->abrirTurno(), ['cliente_operacion' => $registro['operacion_uuid']]);
    $resultados = $this->equipo->subir([$registro, $this->equipo->operacion('venta.registrar', $venta, ['depende_de' => [$registro['operacion_uuid']]])])->json('resultados');
    $clienteId = $resultados[0]['respuesta']['cliente_id'];

    expect(array_column($resultados, 'resultado'))->toBe(['aceptada', 'aceptada'])
        ->and(comoLaA(fn () => DB::table('venta')->where('id', $venta['venta_id'])->value('cliente_id')))->toBe($clienteId)
        ->and($this->equipo->hacer('cliente.registrar', $datos)['respuesta'])->toBe(['cliente_id' => $clienteId, 'ya_existia' => true])
        ->and($this->equipo->hacer('cliente.registrar', [...$datos, 'num_doc' => '123'])['campos'])->toHaveKey('num_doc');
});

it('una comanda repetida solo avanza de estado', function () {
    $areaId = comoLaA(fn () => DB::table('area_preparacion')->where('local_id', $this->a->localId)->value('id'));
    $comanda = [
        'comanda_id' => (string) Str::uuid(), 'venta_id' => (string) Str::uuid(), 'area_preparacion_id' => $areaId, 'tanda' => 1, 'mesa_texto' => 'Mesa 5',
        'mozo_id' => $this->memo, 'enviada_en' => hace(20), 'estado' => 'recibido',
        'items' => [['id' => (string) Str::uuid(), 'linea_id' => (string) Str::uuid(), 'cantidad_mil' => 2000, 'texto' => 'Lomo', 'modificadores' => ['Sin "sal", poco', 'A\\B']]],
    ];
    $enviar = fn (array $cambios = []) => $this->equipo->hacer('comanda.enviar', [...$comanda, ...$cambios])['resultado'];
    expect($enviar())->toBe('aceptada')->and($enviar(['estado' => 'listo', 'listo_en' => hace(5)]))->toBe('aceptada')
        ->and($enviar(['estado' => 'en_preparacion']))->toBe('aceptada');
    $guardada = comoLaA(fn () => DB::table('comanda')->sole());
    expect($guardada->estado)->toBe('listo')->and($guardada->listo_en)->not->toBeNull()->and(filasDe('comanda_item'))->toBe(1)
        ->and(comoLaA(fn () => DB::scalar('select modificadores[1] from comanda_item')))->toBe('Sin "sal", poco')
        ->and($this->equipo->hacer('comanda.enviar', [...$comanda, 'area_preparacion_id' => 999999999])['campos'])->toHaveKey('area_preparacion_id');
});

it('la cocina avisa después que un plato anulado ya estaba preparado', function () {
    $venta = $this->equipo->venta($this->equipo->abrirTurno());
    $this->equipo->hacer('venta.registrar', $venta);
    $anulacionId = (string) Str::uuid();
    $this->equipo->hacer('item.anular', ['anulacion_id' => $anulacionId, 'venta_id' => $venta['venta_id'], 'linea_id' => $venta['lineas'][0]['id'],
        'cantidad_mil' => 1000, 'despues_de_enviar' => false, 'causa' => 'demora', 'ocurrido_en' => hace(5)]);
    $merma = fn (string $id) => $this->equipo->hacer('merma.servicio', ['merma_id' => (string) Str::uuid(), 'anulacion_id' => $id, 'ocurrido_en' => hace(1)]);
    expect(filasDe('merma', ['clase' => 'servicio']))->toBe(0)->and($merma($anulacionId)['resultado'])->toBe('aceptada')
        ->and($merma($anulacionId)['motivo'])->toBe('ya_registrado')->and($merma((string) Str::uuid())['campos'])->toHaveKey('anulacion_id')
        ->and(filasDe('merma', ['clase' => 'servicio', 'item_anulacion_id' => $anulacionId]))->toBe(1);
});

it('guarda por qué se dio una cortesía y no pide comprobante', function () {
    $venta = $this->equipo->venta($this->equipo->abrirTurno(), ['pagos' => [], 'totales' => [
        'consumo_cent' => 0, 'descuento_cent' => 7000, 'recargo_cent' => 0, 'icbper_cent' => 0, 'propina_cent' => 0, 'total_cent' => 0,
    ]], ['total_cent' => 0, 'valor_venta_cent' => 0, 'descuento_cent' => 7000, 'es_cortesia' => true, 'cortesia_causa' => 'Demora en la cocina']);
    $resultado = $this->equipo->hacer('venta.registrar', $venta);
    expect($resultado['respuesta']['diferencias'])->toBe([])
        ->and(comoLaA(fn () => DB::table('venta_detalle')->where('venta_id', $venta['venta_id'])->value('cortesia_causa')))->toBe('Demora en la cocina');
});

it('cada caja conoce su orden en el local y el último pedido que usó', function () {
    $otraId = comoLaA(fn () => DB::table('caja')->insertGetId(['tenant_id' => $this->a->id, 'local_id' => $this->a->localId, 'nombre' => 'Caja 2']));
    $turno = $this->equipo->abrirTurno();
    foreach ([3, 7, 5] as $numero) {
        $this->equipo->hacer('venta.registrar', $this->equipo->venta($turno, ['numero_pedido' => $numero, 'canal' => 'mostrador', 'mesa_id' => null]));
    }
    $datos = $this->equipo->descargar()->json('entidades');
    expect(collect($datos['caja'])->pluck('orden', 'id')->all())->toBe([$this->a->cajaId => 1, $otraId => 2])
        ->and($datos['pedido_del_dia'])->toEqual([['dia_operativo' => now('America/Lima')->toDateString(), 'numero' => 7]]);
    comoLaA(fn () => DB::table('caja')->where('id', $this->a->cajaId)->update(['activa' => false]));
    expect($this->equipo->descargar()->json('entidades.caja'))->toEqual([['id' => $otraId, 'nombre' => 'Caja 2', 'orden' => 2]]);
});
