<?php

use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Permisos\Persona;
use Pos\Infrastructure\Permisos\PinGuardado;
use Tests\Acceso\Entrada;
use Tests\Carta\CartaDePrueba;
use Tests\Dispositivos\EquipoDePrueba;

conDosEmpresas();

beforeEach(function () {
    $this->ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $this->memo = Entrada::persona($this->a->id, 'Memo', RolDeFabrica::Mozo, $this->a->localId);
    $this->carta = CartaDePrueba::crear($this->a);
    CartaDePrueba::crear($this->b);
    Entrada::persona($this->b->id, 'Beto', RolDeFabrica::Dueno);
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('empresa_regimen')->insert([
        ['tenant_id' => $this->a->id, 'regimen' => 'restaurante_mype', 'vigente_desde' => '2026-01-01'],
    ]));
    $this->equipo = EquipoDePrueba::registrar($this->a, 'Ana', $this->ana);
});

function enLaEmpresaA(Closure $accion): mixed
{
    return Tenancy::ejecutarComo(test()->a->id, $accion);
}

it('entrega el local completo y después solo lo que cambió', function () {
    $primera = $this->equipo->descargar()->assertOk()->assertJson(['completa' => true]);
    $datos = $primera->json('entidades');
    expect(array_keys($datos))->toBe([
        'empresa', 'personalizacion', 'local', 'caja', 'ambiente', 'mesa', 'area_preparacion', 'impresora', 'categoria', 'producto', 'modificador_grupo',
        'modificador', 'producto_modificador_grupo', 'lista_precio', 'precio', 'agotado', 'empresa_regimen',
        'tasa_impuesto', 'serie_comprobante', 'turno_caja', 'usuario', 'pedido_del_dia', 'ultima_marca', 'nodo_local',
        'combo_componente', 'combo_sustituto', 'promocion', 'cupon', 'programa_puntos', 'sugerencia',
    ])
        ->and($datos['producto'][0])->toMatchArray(['id' => $this->carta['productoId'], 'nombre' => 'Lomo saltado', 'afectacion_igv' => '10'])
        ->and($datos['precio'][0])->toMatchArray(['precio_cent' => 3500, 'vigente_desde' => '2026-01-01T00:00:00.000Z'])
        ->and($datos['local'][0]['hora_corte'])->toBe('05:00')
        ->and(array_column($datos['serie_comprobante'], 'serie'))->toBe(['B001', 'BC01', 'F001', 'FC01'])
        ->and(collect($datos['tasa_impuesto'])->pluck('regimen')->unique()->values()->all())->toBe(['restaurante_mype', 'icbper']);

    $igual = $this->equipo->descargar($primera->json('marca'))->assertOk();
    expect($igual->json('completa'))->toBeFalse()->and($igual->getContent())->toContain('"entidades":{}');

    enLaEmpresaA(fn () => DB::table('producto')->where('id', $this->carta['productoId'])->update(['activo' => false]));
    $cambio = $this->equipo->descargar($primera->json('marca'))->json('entidades');
    expect(array_keys($cambio))->toBe(['producto', 'precio'])->and($cambio['producto'])->toBe([]);
    $this->equipo->descargar('otra-marca')->assertOk()->assertJson(['completa' => true]);
});

it('incluye la tasa que empieza pronto', function () {
    $this->travelTo('2026-12-20 12:00:00');
    expect(array_column($this->equipo->descargar()->json('entidades.tasa_impuesto'), 'tasa_bp'))->toBe([1050, 1500, null]);
    $this->travelTo('2026-08-20 12:00:00');
    expect(array_column($this->equipo->descargar()->json('entidades.tasa_impuesto'), 'tasa_bp'))->toBe([1050, null]);
});

it('envía el precio vigente y los programados, no los pasados ni los anulados', function () {
    enLaEmpresaA(function () {
        $base = ['tenant_id' => $this->a->id, 'lista_precio_id' => $this->carta['listaId'], 'producto_id' => $this->carta['productoId']];
        DB::table('precio')->insert([
            [...$base, 'precio_cent' => 3600, 'vigente_desde' => '2026-06-01', 'anulado_en' => null, 'anulado_motivo' => null],
            [...$base, 'precio_cent' => 9999, 'vigente_desde' => '2026-07-01', 'anulado_en' => now(), 'anulado_motivo' => 'Error'],
            [...$base, 'precio_cent' => 3900, 'vigente_desde' => '2099-01-01', 'anulado_en' => null, 'anulado_motivo' => null],
        ]);
    });
    expect(array_column($this->equipo->descargar()->json('entidades.precio'), 'precio_cent'))->toBe([3600, 3900]);
});

it('manda a las personas del local con sus permisos y sin datos de más', function () {
    enLaEmpresaA(fn () => Persona::query()->whereKey($this->memo)->update([...PinGuardado::crear('4321'), 'documento' => '44556677', 'costo_hora_cent' => 1234]));
    PersonaActual::olvidar();
    $respuesta = $this->equipo->descargar();
    $personas = collect($respuesta->json('entidades.usuario'))->keyBy('nombre');
    expect($personas->keys()->all())->toBe(['Ana', 'Memo'])
        ->and(array_keys($personas['Memo']))->toBe(['id', 'nombre', 'usuario_pos', 'puesto', 'pin_hash', 'pin_sal', 'pin_iteraciones', 'pide_pin', 'capacidades', 'autoriza_lo_propio', 'topes'])
        ->and($personas['Memo']['capacidades'])->toContain('pedido.tomar')->not->toContain('usuario.gestionar')
        ->and(base64_encode(hash_pbkdf2('sha256', '4321', base64_decode($personas['Memo']['pin_sal']), $personas['Memo']['pin_iteraciones'], 32, true)))->toBe($personas['Memo']['pin_hash'])
        ->and($respuesta->getContent())->not->toContain('44556677')->not->toContain('4321"')->not->toContain('costo_hora')->not->toContain('token')->not->toContain('receta_version');

    enLaEmpresaA(fn () => Persona::query()->whereKey($this->memo)->update(['activo' => false]));
    expect(array_column($this->equipo->descargar()->json('entidades.usuario'), 'nombre'))->toBe(['Ana']);
});

it('no deja pasar nada de otra empresa', function () {
    $propios = enLaEmpresaA(fn () => DB::table('producto')->pluck('id')->all());
    $datos = $this->equipo->descargar()->json('entidades');
    expect(array_column($datos['producto'], 'id'))->toBe($propios)
        ->and(array_column($datos['empresa'], 'id'))->toBe([$this->a->id])
        ->and(array_column($datos['mesa'], 'id'))->toBe([$this->a->mesaId])
        ->and(array_column($datos['usuario'], 'nombre'))->not->toContain('Beto');
});

it('entrega el turno abierto para continuarlo en otro equipo', function () {
    $turno = $this->equipo->abrirTurno();
    expect($this->equipo->descargar()->json('entidades.turno_caja.0'))->toMatchArray(['id' => $turno, 'abierto_por' => $this->ana, 'fondo_cent' => 10000]);
});

it('en un local copiado manda el área propia del plato, también si es copia de una copia', function () {
    $areaPropia = enLaEmpresaA(function () {
        $original = DB::table('producto')->where('id', $this->carta['productoId'])->value('area_preparacion_id');
        $crear = fn (string $tabla, array $fila): int => DB::table($tabla)->insertGetId(['tenant_id' => $this->a->id, ...$fila]);
        $sur = $crear('local', ['nombre' => 'Sur', 'direccion' => 'Av. 2']);
        $enSur = $crear('area_preparacion', ['local_id' => $sur, 'nombre' => 'Parrilla', 'copiada_de_id' => $original]);
        DB::table('producto')->where('id', $this->carta['productoId'])->update(['area_preparacion_id' => $crear('area_preparacion', ['local_id' => $sur, 'nombre' => 'Horno'])]);
        $propia = $crear('area_preparacion', ['local_id' => $this->a->localId, 'nombre' => 'Horno', 'copiada_de_id' => $crear('area_preparacion', [
            'local_id' => $sur, 'nombre' => 'Horno 2', 'copiada_de_id' => DB::table('producto')->where('id', $this->carta['productoId'])->value('area_preparacion_id'),
        ])]);
        expect($enSur)->not->toBe($propia);

        return $propia;
    });
    $plato = collect($this->equipo->descargar()->json('entidades.producto'))->firstWhere('id', $this->carta['productoId']);
    expect($plato['area_preparacion_id'])->toBe($areaPropia);
});
