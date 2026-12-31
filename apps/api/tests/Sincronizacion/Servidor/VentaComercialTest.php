<?php

use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Application\Clientes\TarjetasDeRegalo;
use Pos\Domain\Costeo\Ingrediente;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Clientes\TarjetaDeRegalo;
use Tests\Acceso\Entrada;
use Tests\Carta\CartaDePrueba;
use Tests\Comercial\Servidor\ComercialDePrueba as Comercial;
use Tests\Costeo\Servidor\Cocina;
use Tests\Dispositivos\EquipoDePrueba;

conDosEmpresas();

beforeEach(function () {
    $this->ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    Entrada::persona($this->b->id, 'Beto', RolDeFabrica::Dueno);
    $this->equipo = EquipoDePrueba::registrar($this->a, 'Ana', $this->ana);
    $this->enA = fn (Closure $accion): mixed => Tenancy::ejecutarComo($this->a->id, function () use ($accion): mixed {
        PersonaActual::fijar($this->ana);
        try {
            return $accion();
        } finally {
            PersonaActual::olvidar();
        }
    });
    $this->revisiones = fn (): array => ($this->enA)(fn () => DB::table('bandeja_revision')->orderBy('id')->pluck('tipo')->all());
    $this->pagada = fn (string $turno, array $pago): array => $this->equipo->venta($turno, ['pagos' => [['id' => (string) Str::uuid(), 'forma' => 'tarjeta_regalo', 'monto_cent' => 7000, ...$pago]]]);
});

it('vende un combo con su promoción, guarda sus platos y descuenta los insumos de cada uno', function () {
    $carta = CartaDePrueba::crear($this->a);
    [$pan, $plato] = ($this->enA)(function () use ($carta) {
        $pan = Cocina::insumo('Pan');
        Cocina::comprar($this->a->localId, $pan, 1000, 3000);

        return [$pan, Cocina::plato('Hamburguesa', $carta['categoriaId'], [new Ingrediente($pan, 100_000, 10_000)])];
    });
    $combo = Comercial::pedir('POST', 'combos', ['nombre' => 'Dúo', 'categoria_id' => $carta['categoriaId'], 'componentes' => [['producto_id' => $plato, 'cantidad' => 2]]])->assertCreated();
    $promocion = Comercial::pedir('POST', 'promociones', Comercial::promocion(['nombre' => 'Diez por ciento']))->assertCreated()->json('id');
    $lineaId = (string) Str::uuid();
    $componenteId = (string) Str::uuid();
    $agregado = now('UTC')->addSecond()->toIso8601ZuluString();
    $venta = $this->equipo->venta($this->equipo->abrirTurno(), [
        'totales' => ['consumo_cent' => 6300, 'descuento_cent' => 700, 'recargo_cent' => 0, 'icbper_cent' => 0, 'propina_cent' => 0, 'total_cent' => 6300],
        'promociones' => [['promocion_id' => $promocion, 'nombre' => 'Diez por ciento', 'descuento_cent' => 700, 'lineas' => [['linea_id' => $lineaId, 'descuento_cent' => 700]]]],
    ], [
        'id' => $lineaId, 'producto_id' => $combo->json('id'), 'nombre' => 'Dúo', 'descuento_cent' => 700, 'total_cent' => 6300, 'valor_venta_cent' => 6300, 'agregado_en' => $agregado,
        'componentes' => [['id' => $componenteId, 'componente_id' => $combo->json('componentes.0.id'), 'producto_id' => $plato, 'nombre' => 'Hamburguesa', 'cantidad_mil' => 2000, 'recargo_cent' => 0]],
    ]);
    $resultado = $this->equipo->hacer('venta.registrar', $venta);

    expect($resultado['respuesta']['diferencias'])->toBe([])->and(($this->revisiones)())->toBe([]);
    $guardado = ($this->enA)(fn () => [
        DB::table('venta_detalle_componente')->where('id', $componenteId)->value('nombre'),
        DB::table('venta_promocion')->where('venta_id', $venta['venta_id'])->value('descuento_cent'),
        (int) DB::table('movimiento_inventario')->where('insumo_id', $pan)->where('origen_id', $venta['venta_id'])->sum('cantidad_mil'),
        DB::table('venta_detalle')->where('id', $lineaId)->value('costo_unit_mc') > 0,
    ]);
    expect($guardado)->toBe(['Hamburguesa', 700, -400_000, true]);
});

it('consume la tarjeta de regalo una sola vez y devuelve el saldo si la venta se anula', function () {
    $turno = $this->equipo->abrirTurno();
    $codigo = ($this->enA)(fn () => TarjetasDeRegalo::emitir(10000, null)->codigo);
    $saldo = fn (): int => ($this->enA)(fn () => TarjetaDeRegalo::query()->where('codigo', $codigo)->sole()->saldo_cent);
    $operacion = $this->equipo->operacion('venta.registrar', $venta = ($this->pagada)($turno, ['tarjeta_codigo' => $codigo, 'referencia' => substr($codigo, -4)]));
    $this->equipo->subir([$operacion]);
    $this->equipo->subir([$operacion]);

    expect($saldo())->toBe(3000)->and(($this->revisiones)())->toBe([])
        ->and(($this->enA)(fn () => DB::table('venta_pago')->where('venta_id', $venta['venta_id'])->value('tarjeta_regalo_id')))->not->toBeNull();
    $this->equipo->hacer('venta.anular', ['venta_id' => $venta['venta_id'], 'turno_id' => $turno, 'motivo' => 'Se cobró dos veces', 'anulado_en' => now('UTC')->toIso8601ZuluString()]);
    expect($saldo())->toBe(10000);
});

it('no pierde la venta si la tarjeta no alcanza: la deja por revisar', function (array $pago) {
    $turno = $this->equipo->abrirTurno();
    $codigo = ($this->enA)(fn () => TarjetasDeRegalo::emitir(5000, null)->codigo);
    $pago = array_map(fn (mixed $valor): mixed => $valor === 'esta' ? $codigo : $valor, $pago);
    expect($this->equipo->hacer('venta.registrar', ($this->pagada)($turno, $pago))['resultado'])->toBe('aceptada')
        ->and(($this->revisiones)())->toBe(['tarjeta_regalo_sin_red'])
        ->and(($this->enA)(fn () => TarjetaDeRegalo::query()->where('codigo', $codigo)->sole()->saldo_cent))->toBe(5000);
})->with(['saldo menor' => [['tarjeta_codigo' => 'esta', 'tarjeta_sin_red' => true]], 'no existe' => [['tarjeta_codigo' => 'AAAA']], 'sin código' => [[]]]);

it('la caja vende y consulta una tarjeta, y quien no mueve dinero no la vende', function () {
    $pedir = fn (string $token, string $ruta, array $datos) => test()->withToken($token)
        ->postJson("v1/tarjetas-regalo/$ruta", ['local_id' => $this->a->localId, ...$datos], ['X-Usuario-Id' => (string) $this->ana, 'Idempotency-Key' => (string) Str::uuid()]);
    $codigo = $pedir($this->equipo->token, 'venta', ['monto_cent' => 5000])->assertCreated()->json('codigo');
    $pedir($this->equipo->token, 'consulta', ['codigo' => strtolower($codigo)])->assertOk()->assertJson(['saldo_cent' => 5000, 'estado' => 'vigente']);
    $pedir($this->equipo->token, 'venta', ['monto_cent' => 10])->assertUnprocessable();
    $memo = Entrada::persona($this->a->id, 'Memo', RolDeFabrica::Mozo, $this->a->localId);
    test()->withToken($this->equipo->token)->postJson('v1/tarjetas-regalo/venta', ['local_id' => $this->a->localId, 'monto_cent' => 5000],
        ['X-Usuario-Id' => (string) $memo, 'Idempotency-Key' => (string) Str::uuid()])->assertForbidden();
});
