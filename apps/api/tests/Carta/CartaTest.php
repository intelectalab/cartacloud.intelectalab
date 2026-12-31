<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pos\Domain\Permisos\RolDeFabrica;
use Tests\Acceso\Entrada;
use Tests\Carta\CartaDePrueba;

conDosEmpresas();

beforeEach(function () {
    Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Administrador);
    Entrada::persona($this->a->id, 'Coco', RolDeFabrica::Cocina, $this->a->localId);
    $this->carta = CartaDePrueba::crear($this->a);
    $this->ajena = CartaDePrueba::crear($this->b);
});

function pedir(string $metodo, string $ruta, array $datos = [], string $quien = 'Ana'): TestResponse
{
    return test()->withToken(Entrada::token($quien))->json($metodo, "v1/$ruta", $datos, ['Idempotency-Key' => (string) Str::uuid()]);
}

function bitacoraDeCarta(): array
{
    return Tenancy::ejecutarComo(test()->a->id, fn () => DB::table('auditoria')->whereNotNull('objeto_tipo')
        ->whereRaw("split_part(accion, '.', 1) in ('carta', 'precio', 'agotado')")->orderBy('id')->get(['accion', 'objeto_tipo', 'detalle'])->all());
}

it('crea, edita y archiva una categoría, y lo anota', function () {
    $id = pedir('POST', 'categorias', ['nombre' => 'Postres', 'orden' => 3])->assertCreated()->assertJson(['activa' => true])->assertJsonMissing(['tenant_id' => $this->a->id])->json('id');
    pedir('PATCH', "categorias/$id", ['nombre' => 'Dulces'])->assertOk()->assertJson(['nombre' => 'Dulces', 'orden' => 3]);
    pedir('POST', "categorias/$id/baja", [])->assertUnprocessable();
    pedir('POST', "categorias/$id/baja", ['motivo' => 'Ya no va'])->assertNoContent();
    pedir('GET', "categorias/$id")->assertJsonPath('activa', false);
    pedir('POST', 'productos', ['nombre' => 'Flan', 'categoria_id' => $id])->assertConflict()->assertJsonPath('codigo', 'esta_archivado');
    pedir('POST', "categorias/$id/alta")->assertNoContent();

    $registros = bitacoraDeCarta();
    expect(array_column($registros, 'accion'))->toBe(['carta.crear', 'carta.editar', 'carta.archivar', 'carta.reactivar'])
        ->and(json_decode($registros[1]->detalle, true))->toEqual(['antes' => ['nombre' => 'Postres'], 'despues' => ['nombre' => 'Dulces']])
        ->and(json_decode($registros[2]->detalle, true))->toBe(['motivo' => 'Ya no va']);
});

it('no archiva lo que está en uso', function () {
    $motivo = ['motivo' => 'x'];
    pedir('POST', "categorias/{$this->carta['categoriaId']}/baja", $motivo)->assertJsonPath('codigo', 'categoria_en_uso');
    pedir('POST', "areas-preparacion/{$this->carta['areaId']}/baja", $motivo)->assertJsonPath('codigo', 'area_en_uso');
    pedir('POST', "modificador-grupos/{$this->carta['grupoId']}/baja", $motivo)->assertJsonPath('codigo', 'grupo_en_uso');
    pedir('POST', "productos/{$this->carta['productoId']}/baja", $motivo)->assertNoContent();
    pedir('POST', "categorias/{$this->carta['categoriaId']}/baja", $motivo)->assertNoContent();
    pedir('POST', "productos/{$this->carta['productoId']}/alta")->assertConflict()->assertJsonPath('codigo', 'esta_archivado');
});

it('crea un plato con sus datos y sus variantes', function () {
    $plato = ['nombre' => 'Pollo a la brasa', 'categoria_id' => $this->carta['categoriaId'], 'area_preparacion_id' => $this->carta['areaId'], 'afectacion_igv' => '10', 'tanda_sugerida' => 'fondo'];
    $pollo = pedir('POST', 'productos', $plato)->assertCreated()->assertJson([...$plato, 'tipo' => 'simple', 'activo' => true])->json('id');
    $cuarto = pedir('POST', 'productos', [...$plato, 'nombre' => '1/4 de pollo', 'variante_de_id' => $pollo])->assertCreated()->json('id');

    pedir('GET', "productos/$pollo")->assertJsonPath('variantes.*.id', [$cuarto]);
    foreach ([['POST', 'productos', [...$plato, 'variante_de_id' => $cuarto]], ['PATCH', "productos/$pollo", ['variante_de_id' => $this->carta['productoId']]], ['PATCH', "productos/{$this->carta['productoId']}", ['variante_de_id' => $this->carta['productoId']]]] as $caso) {
        pedir(...$caso)->assertUnprocessable()->assertJsonStructure(['campos' => ['variante_de_id']]);
    }
    pedir('POST', "productos/$pollo/baja", ['motivo' => 'x'])->assertJsonPath('codigo', 'tiene_variantes');
    pedir('POST', 'productos', [...$plato, 'afectacion_igv' => '99', 'tanda_sugerida' => 'otra'])->assertUnprocessable()->assertJsonStructure(['campos' => ['afectacion_igv', 'tanda_sugerida']]);
});

it('no mezcla datos de otra empresa', function () {
    pedir('POST', 'productos', ['nombre' => 'X', 'categoria_id' => $this->ajena['categoriaId']])->assertUnprocessable()->assertJsonPath('codigo', 'relacion_invalida');
    pedir('PATCH', "productos/{$this->carta['productoId']}", ['area_preparacion_id' => $this->ajena['areaId']])->assertUnprocessable();
    pedir('POST', "productos/{$this->carta['productoId']}/modificador-grupos", ['grupos' => [$this->ajena['grupoId']]])->assertUnprocessable();
    pedir('PATCH', "productos/{$this->ajena['productoId']}", ['nombre' => 'X'])->assertNotFound();
    pedir('POST', "listas-precio/{$this->ajena['listaId']}/precios", ['producto_id' => $this->carta['productoId'], 'precio_cent' => 1])->assertNotFound();
    pedir('POST', "listas-precio/{$this->carta['listaId']}/precios", ['producto_id' => $this->ajena['productoId'], 'precio_cent' => 1])->assertUnprocessable();
    pedir('POST', 'agotados', ['local_id' => $this->b->localId, 'producto_id' => $this->carta['productoId']])->assertUnprocessable();
});

it('un grupo nunca queda con menos opciones que su mínimo', function () {
    $grupo = ['nombre' => 'Guarnición', 'minimo' => 2, 'maximo' => 2, 'modificadores' => [['nombre' => 'Papas'], ['nombre' => 'Arroz', 'precio_cent' => 200]]];
    pedir('POST', 'modificador-grupos', [...$grupo, 'minimo' => 3])->assertUnprocessable()->assertJsonStructure(['campos' => ['maximo']]);
    pedir('POST', 'modificador-grupos', [...$grupo, 'minimo' => 3, 'maximo' => 3])->assertJsonPath('codigo', 'faltan_opciones');
    pedir('POST', 'modificador-grupos', [...$grupo, 'modificadores' => [['nombre' => 'Sin papas', 'precio_cent' => -100], ['nombre' => 'x']]])->assertUnprocessable();

    $creado = pedir('POST', 'modificador-grupos', $grupo)->assertCreated()->assertJsonPath('modificadores.1.precio_cent', 200);
    [$id, $papas] = [$creado->json('id'), $creado->json('modificadores.0.id')];
    pedir('POST', "modificadores/$papas/baja", ['motivo' => 'x'])->assertJsonPath('codigo', 'faltan_opciones');
    pedir('POST', "modificador-grupos/$id/modificadores", ['nombre' => 'Yuca'])->assertCreated();
    pedir('POST', "modificadores/$papas/baja", ['motivo' => 'x'])->assertNoContent();
    pedir('PATCH', "modificador-grupos/$id", ['minimo' => 3, 'maximo' => 3])->assertJsonPath('codigo', 'faltan_opciones');
    pedir('PATCH', "modificador-grupos/$id", ['maximo' => 1])->assertUnprocessable();
});

it('elige los grupos de un plato en orden y permite quitarlos y devolverlos', function () {
    $otro = pedir('POST', 'modificador-grupos', ['nombre' => 'Salsa', 'minimo' => 0, 'maximo' => 1, 'modificadores' => [['nombre' => 'Ají']]])->json('id');
    $ruta = "productos/{$this->carta['productoId']}/modificador-grupos";
    pedir('POST', $ruta, ['grupos' => [$otro, $this->carta['grupoId']]])->assertJsonPath('grupos.*.id', [$otro, $this->carta['grupoId']]);
    pedir('POST', $ruta, ['grupos' => []])->assertJsonPath('grupos', []);
    pedir('POST', $ruta, ['grupos' => [$this->carta['grupoId']]])->assertJsonPath('grupos.*.id', [$this->carta['grupoId']]);
    pedir('POST', $ruta, ['grupos' => [$otro, $otro]])->assertUnprocessable();
});

it('un precio futuro no cambia el actual hasta su fecha', function () {
    $ruta = "listas-precio/{$this->carta['listaId']}/precios";
    $actual = fn () => pedir('GET', "productos/{$this->carta['productoId']}")->json('precios.0.precio_cent');
    $nuevo = fn (int $cent, ?string $desde = null) => pedir('POST', $ruta, ['producto_id' => $this->carta['productoId'], 'precio_cent' => $cent, 'vigente_desde' => $desde]);
    $manana = now()->addDay()->startOfSecond();

    $nuevo(3900, $manana->setTimezone('America/Lima')->format('Y-m-d\TH:i:sP'))->assertCreated()->assertJsonPath('programado', true);
    expect($actual())->toBe(3500);
    $this->travelTo($manana->addSecond());
    expect($actual())->toBe(3900);
    $nuevo(4000)->assertCreated()->assertJsonPath('programado', false);
    expect($actual())->toBe(4000);
    $nuevo(1, now()->subHour()->format('Y-m-d\TH:i:sP'))->assertUnprocessable()->assertJsonStructure(['campos' => ['vigente_desde']]);
    $nuevo(1, '2027-01-01')->assertUnprocessable();
    pedir('GET', $ruta)->assertJsonPath('datos.*.precio_cent', [4000, 3900, 3500]);
});

it('anula un precio programado, pero no uno que ya empezó', function () {
    $ruta = "listas-precio/{$this->carta['listaId']}/precios";
    $datos = ['producto_id' => $this->carta['productoId'], 'precio_cent' => 9900, 'vigente_desde' => now()->addDay()->format('Y-m-d\TH:i:sP')];
    $id = pedir('POST', $ruta, $datos)->json('id');
    pedir('POST', $ruta, $datos)->assertConflict();
    pedir('POST', "precios/$id/anulacion", ['motivo' => 'Error'])->assertNoContent();
    pedir('POST', $ruta, $datos)->assertCreated();
    $vigente = pedir('GET', $ruta)->json('datos.1.id');
    pedir('POST', "precios/$vigente/anulacion", ['motivo' => 'x'])->assertConflict()->assertJsonPath('codigo', 'precio_vigente');
});

it('una empresa nueva empieza con la lista General', function () {
    pedir('GET', 'listas-precio?q=General')->assertJsonCount(1, 'datos')
        ->assertJson(['datos' => [['nombre' => 'General', 'local_id' => null, 'canal' => null]]]);
});

it('hay una sola lista por local y canal', function () {
    $crear = fn (?int $local, ?string $canal) => pedir('POST', 'listas-precio', ['nombre' => 'Lista', 'local_id' => $local, 'canal' => $canal]);
    $local = $this->a->localId;
    $crear(null, null)->assertConflict()->assertJsonPath('codigo', 'lista_repetida');
    foreach ([[null, 'delivery'], [$local, null], [$local, 'delivery']] as $alcance) {
        $crear(...$alcance)->assertCreated();
        $crear(...$alcance)->assertConflict()->assertJsonPath('codigo', 'lista_repetida');
    }
    expect(fn () => Tenancy::ejecutarComo($this->a->id, fn () => DB::table('lista_precio')->insert(['tenant_id' => $this->a->id, 'nombre' => 'Otra'])))
        ->toThrow(QueryException::class, 'ux_lista_precio_alcance');
});

it('la cocina marca y retira agotados en su local, y nada más', function () {
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('agotado')->update(['hasta' => now()]));
    $datos = ['local_id' => $this->a->localId, 'producto_id' => $this->carta['productoId']];
    $id = pedir('POST', 'agotados', $datos, 'Coco')->assertCreated()->json('id');
    pedir('POST', 'agotados', $datos, 'Coco')->assertCreated()->assertJsonPath('id', $id);
    pedir('GET', "agotados?local_id={$this->a->localId}", [], 'Coco')->assertJsonPath('datos.*.id', [$id]);
    pedir('GET', 'agotados', [], 'Coco')->assertForbidden();
    pedir('POST', "agotados/$id/retiro", [], 'Coco')->assertNoContent();
    pedir('GET', "agotados?local_id={$this->a->localId}", [], 'Coco')->assertJsonPath('datos', []);
    pedir('GET', 'productos', [], 'Coco')->assertForbidden();
    pedir('GET', 'listas-precio', [], 'Coco')->assertForbidden();
    expect(array_column(bitacoraDeCarta(), 'accion'))->toBe(['agotado.marcar', 'agotado.retirar']);
});

it('el tiempo crítico de un área supera al de aviso', function () {
    pedir('POST', 'areas-preparacion', ['local_id' => $this->a->localId, 'nombre' => 'Barra'])->assertCreated()->assertJson(['umbral_alerta_seg' => 600, 'usa_pantalla' => false]);
    pedir('PATCH', "areas-preparacion/{$this->carta['areaId']}", ['umbral_alerta_seg' => 1200])->assertUnprocessable()->assertJsonStructure(['campos' => ['umbral_critico_seg']]);
});
