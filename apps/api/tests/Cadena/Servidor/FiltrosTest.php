<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Permisos\Local;
use Tests\Cadena\Servidor\Marca;
use Tests\Costeo\Servidor\Api\CostosPorApi;

conDosEmpresas();

function filtrar(string $ruta, array $filtros, string $campo, string $quien = 'Ana'): array
{
    $vistos = CostosPorApi::pedir('GET', $ruta, $filtros, $quien)->assertOk()->json("datos.*.$campo");
    sort($vistos);

    return $vistos;
}

function mover(string $tabla, int|string $id, array $datos): void
{
    Tenancy::ejecutarComo(test()->a->id, fn () => DB::table($tabla)->where('id', $id)->update($datos));
}

function revisarFechas(string $ruta, string $quien = 'Ana'): void
{
    CostosPorApi::pedir('GET', $ruta, ['desde' => '2026-12-11', 'hasta' => '2026-12-10'], $quien)->assertStatus(422);
    CostosPorApi::pedir('GET', $ruta, ['desde' => 'ayer'], $quien)->assertStatus(422);
}

describe('listas e incidencias', function () {
    beforeEach(function () {
        $this->surco = CostosPorApi::equipo($this->a);
        $this->persona = fn (string $nombre): int => Tenancy::ejecutarComo($this->a->id, fn () => DB::table('usuario')->where('nombre', $nombre)->value('id'));
        $crear = fn (string $nombre, string $momento): int => CostosPorApi::pedir('POST', 'listas-control', [
            'nombre' => $nombre, 'momento' => $momento, 'items' => [['texto' => 'Revisar', 'obligatorio' => false, 'exige_foto' => false, 'peso' => 1]],
        ])->assertCreated()->json('id');
        [$this->apertura, $this->cierre] = [$crear('Abrir salón', 'apertura'), $crear('Cerrar cocina', 'cierre')];
        $empezar = fn (int $plantilla, int $local, string $quien): string => CostosPorApi::pedir('POST', 'listas-llenadas', ['local_id' => $local, 'plantilla_id' => $plantilla], $quien)->assertCreated()->json('id');
        [$this->una, $this->otra] = [$empezar($this->apertura, $this->a->localId, 'Sara'), $empezar($this->cierre, $this->surco, 'Nora')];
        CostosPorApi::pedir('POST', "listas-llenadas/$this->otra/firma", [], 'Nora')->assertNoContent();
        mover('checklist_ejecucion', $this->una, ['iniciado_en' => '2026-12-11 09:30+00']);
        mover('checklist_ejecucion', $this->otra, ['iniciado_en' => '2026-12-12 15:00+00']);
    });

    it('filtra las listas llenadas', function (Closure $filtros, array $esperadas) {
        expect(filtrar('listas-llenadas', $filtros->call($this), 'lista'))->toBe($esperadas);
    })->with([
        'desde' => [fn () => ['desde' => '2026-12-11'], ['Cerrar cocina']],
        'hasta, con la hora de corte' => [fn () => ['hasta' => '2026-12-10'], ['Abrir salón']],
        'un día sin listas' => [fn () => ['desde' => '2026-12-11', 'hasta' => '2026-12-11'], []],
        'estado' => [fn () => ['estado' => 'firmada'], ['Cerrar cocina']],
        'local' => [fn () => ['local_id' => $this->surco], ['Cerrar cocina']],
        'plantilla' => [fn () => ['plantilla_id' => $this->apertura], ['Abrir salón']],
        'tipo' => [fn () => ['momento' => 'apertura'], ['Abrir salón']],
        'responsable que empezó' => [fn () => ['responsable_id' => ($this->persona)('Sara')], ['Abrir salón']],
        'texto en la lista' => [fn () => ['q' => 'COCINA'], ['Cerrar cocina']],
        'texto en la persona' => [fn () => ['q' => 'sara'], ['Abrir salón']],
        'texto en el local' => [fn () => ['q' => 'surc'], ['Cerrar cocina']],
        'combinados' => [fn () => ['q' => 'surc', 'momento' => 'apertura'], []],
    ]);

    it('filtra las plantillas por tipo, estado y texto', function () {
        expect(filtrar('listas-control', ['momento' => 'cierre'], 'nombre'))->toBe(['Cerrar cocina'])
            ->and(filtrar('listas-control', ['q' => 'salón'], 'nombre'))->toBe(['Abrir salón'])
            ->and(filtrar('listas-control', ['activas' => 'false'], 'nombre'))->toBe([]);
    });

    it('filtra las incidencias', function (Closure $filtros, array $esperadas) {
        $reportar = fn (string $que, int $local, string $quien): int => CostosPorApi::pedir('POST', 'incidencias', ['local_id' => $local, 'descripcion' => $que], $quien)->assertCreated()->json('id');
        mover('incidencia', $reportar('Fuga de gas', $this->a->localId, 'Sara'), ['creado_en' => '2026-12-10 15:00+00']);
        $foco = $reportar('Foco quemado', $this->surco, 'Nora');
        CostosPorApi::pedir('POST', "incidencias/$foco/atencion")->assertNoContent();
        mover('incidencia', $foco, ['creado_en' => '2026-12-12 15:00+00']);

        expect(filtrar('incidencias', $filtros->call($this), 'descripcion'))->toBe($esperadas);
    })->with([
        'desde' => [fn () => ['desde' => '2026-12-11'], ['Foco quemado']],
        'hasta' => [fn () => ['hasta' => '2026-12-11'], ['Fuga de gas']],
        'estado' => [fn () => ['estado' => 'abierta'], ['Fuga de gas']],
        'local' => [fn () => ['local_id' => $this->surco], ['Foco quemado']],
        'quien reportó' => [fn () => ['responsable_id' => ($this->persona)('Sara')], ['Fuga de gas']],
        'quien atiende' => [fn () => ['responsable_id' => ($this->persona)('Ana')], ['Foco quemado']],
        'texto' => [fn () => ['q' => 'gas'], ['Fuga de gas']],
    ]);

    it('el texto y el responsable no abren locales ajenos', function () {
        expect(filtrar('listas-llenadas', ['q' => 'cocina'], 'lista', 'Sara'))->toBe([])
            ->and(filtrar('listas-llenadas', ['responsable_id' => ($this->persona)('Nora')], 'lista', 'Sara'))->toBe([]);
        revisarFechas('listas-llenadas');
        revisarFechas('incidencias');
    });
});

describe('cocina central', function () {
    beforeEach(function () {
        $this->surco = CostosPorApi::equipo($this->a);
        $central = fn (string $nombre): int => Tenancy::ejecutarComo($this->a->id, fn () => Local::query()->create(['nombre' => $nombre, 'direccion' => 'x', 'tipo' => 'cocina_central'])->id);
        [$this->norte, $this->sur] = [$central('Central Norte'), $central('Central Sur')];
        $this->persona = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('usuario')->pluck('id', 'nombre')->all());
        $pollo = CostosPorApi::insumo();
        foreach (['Salsa', 'Masa'] as $nombre) {
            $this->{$nombre} = CostosPorApi::insumo(['nombre' => $nombre, 'es_preparacion' => true]);
            CostosPorApi::pedir('POST', "insumos/{$this->{$nombre}}/receta", ['rendimiento_mil' => 1000000, 'ingredientes' => [['insumo_id' => $pollo, 'cantidad_neta_mil' => 1000000, 'rendimiento_bp' => 10000]]])->assertSuccessful();
        }
        $producir = fn (int $donde, int $que): int => CostosPorApi::pedir('POST', 'lotes', ['central_id' => $donde, 'insumo_id' => $que, 'tandas_mil' => 1000, 'producido_mil' => 1000])->assertCreated()->json('id');
        [$this->deSalsa, $this->deMasa] = [$producir($this->norte, $this->Salsa), $producir($this->sur, $this->Masa)];
        mover('lote_produccion', $this->deSalsa, ['producido_en' => '2026-12-10 15:00+00', 'codigo_lote' => 'L261210-07', 'registrado_por' => $this->persona['Sara']]);
        mover('lote_produccion', $this->deMasa, ['producido_en' => '2026-12-12 15:00+00']);
        $pedir = fn (int $para, int $de, int $que, string $quien): int => CostosPorApi::pedir('POST', 'pedidos-central', [
            'local_origen_id' => $para, 'central_id' => $de, 'lineas' => [['insumo_id' => $que, 'pedido_mil' => 1000]],
        ], $quien)->assertCreated()->json('id');
        [$this->uno, $this->dos] = [$pedir($this->a->localId, $this->norte, $this->Salsa, 'Sara'), $pedir($this->surco, $this->sur, $this->Masa, 'Nora')];
        $linea = CostosPorApi::pedir('GET', "pedidos-central/$this->dos")->json('lineas.0.id');
        CostosPorApi::pedir('POST', "pedidos-central/$this->dos/despacho", ['lineas' => [['linea_id' => $linea, 'despachado_mil' => 1000, 'lote_id' => $this->deMasa]]])->assertNoContent();
        mover('pedido_central', $this->uno, ['pedido_en' => '2026-12-10 15:00+00']);
        mover('pedido_central', $this->dos, ['pedido_en' => '2026-12-12 15:00+00', 'despachado_en' => '2026-12-12 16:00+00']);
    });

    it('filtra los lotes', function (Closure $filtros, array $esperados) {
        expect(filtrar('lotes', $filtros->call($this), 'insumo'))->toBe($esperados);
    })->with([
        'desde' => [fn () => ['desde' => '2026-12-11'], ['Masa']],
        'hasta' => [fn () => ['hasta' => '2026-12-11'], ['Salsa']],
        'cocina' => [fn () => ['central_id' => $this->norte], ['Salsa']],
        'preparación' => [fn () => ['insumo_id' => $this->Masa], ['Masa']],
        'con saldo' => [fn () => ['con_saldo' => 'true'], ['Salsa']],
        'sin saldo' => [fn () => ['con_saldo' => 'false'], ['Masa']],
        'responsable' => [fn () => ['responsable_id' => $this->persona['Sara']], ['Salsa']],
        'código' => [fn () => ['q' => '261210'], ['Salsa']],
        'texto en la preparación' => [fn () => ['q' => 'mas'], ['Masa']],
    ]);

    it('filtra los pedidos', function (Closure $filtros, array $esperados) {
        expect(filtrar('pedidos-central', $filtros->call($this), 'local'))->toBe($esperados);
    })->with([
        'desde' => [fn () => ['desde' => '2026-12-11'], ['Surco']],
        'hasta' => [fn () => ['hasta' => '2026-12-11'], ['Centro']],
        'local' => [fn () => ['local_id' => $this->surco], ['Surco']],
        'cocina' => [fn () => ['central_id' => $this->norte], ['Centro']],
        'estado' => [fn () => ['estado' => 'despachado'], ['Surco']],
        'quien pidió' => [fn () => ['responsable_id' => $this->persona['Sara']], ['Centro']],
        'quien despachó' => [fn () => ['responsable_id' => $this->persona['Ana']], ['Surco']],
        'número' => [fn () => ['q' => (string) $this->uno], ['Centro']],
        'texto en el local' => [fn () => ['q' => 'surc'], ['Surco']],
        'texto en la cocina' => [fn () => ['q' => 'norte'], ['Centro']],
        'texto en el producto' => [fn () => ['q' => 'salsa'], ['Centro']],
    ]);

    it('revisa las fechas de lotes y pedidos', function () {
        revisarFechas('lotes');
        revisarFechas('pedidos-central');
    });
});

describe('franquicias', function () {
    beforeEach(function () {
        Marca::duenos($this->a, $this->b);
        $this->franquicia = Marca::unir();
    });

    it('filtra las franquicias', function (array $filtros, int $cuantas) {
        expect(filtrar('franquicias', $filtros, 'nombre', 'Marca'))->toHaveCount($cuantas);
    })->with([
        'comparte' => [['comparte' => 'true'], 1], 'no comparte' => [['comparte' => 'false'], 0],
        'activas' => [['activas' => 'true'], 1], 'terminadas' => [['activas' => 'false'], 0],
        'desde' => [['desde' => '2026-01-01'], 1], 'desde después' => [['desde' => '2026-01-02'], 0], 'hasta antes' => [['hasta' => '2025-12-31'], 0],
        'texto' => [['q' => 'norte'], 1], 'otro texto' => [['q' => 'sur'], 0],
    ]);

    it('filtra las invitaciones', function (array $filtros, int $cuantas) {
        Marca::invitar(['nombre' => 'Sede Sur', 'ruc' => '20333333333']);
        mover('franquicia_invitacion', Tenancy::ejecutarComo($this->a->id, fn () => DB::table('franquicia_invitacion')->where('nombre', 'Sede Sur')->value('id')), ['creada_en' => '2026-12-11 04:00+00']);

        expect(filtrar('franquicias/invitaciones', $filtros, 'nombre', 'Marca'))->toHaveCount($cuantas);
    })->with([
        'hasta, en la hora de Lima' => [['hasta' => '2026-12-10'], 1], 'desde' => [['desde' => '2026-12-11'], 0],
        'texto' => [['q' => '2033'], 1], 'otro texto' => [['q' => 'norte'], 0],
    ]);

    it('filtra las regalías', function (Closure $filtros, int $cuantas) {
        $id = Marca::pedir('POST', "franquicias/$this->franquicia/regalias", ['mes' => Marca::mesPasado(), 'venta_neta_cent' => 0])->assertCreated()->json('id');
        Marca::pedir('POST', "regalias/$id/anulacion", ['motivo' => 'Prueba'])->assertNoContent();
        Marca::pedir('POST', "franquicias/$this->franquicia/regalias", ['mes' => Marca::mesPasado(), 'venta_neta_cent' => 0])->assertCreated();

        expect(filtrar('regalias', $filtros->call($this), 'id', 'Marca'))->toHaveCount($cuantas);
    })->with([
        'franquicia' => [fn () => ['franquicia_id' => $this->franquicia], 2],
        'por facturar' => [fn () => ['estado' => 'por_facturar'], 1], 'facturadas' => [fn () => ['estado' => 'facturada'], 0], 'anuladas' => [fn () => ['estado' => 'anulada'], 1],
        'cae dentro' => [fn () => ['desde' => Marca::mesPasado('-15'), 'hasta' => Marca::mesPasado('-16')], 2],
        'desde después' => [fn () => ['desde' => substr(now()->toDateString(), 0, 8).'02'], 0],
        'hasta antes' => [fn () => ['hasta' => '2026-01-01'], 0],
        'texto' => [fn () => ['q' => 'norte'], 2], 'otro texto' => [fn () => ['q' => 'sur'], 0],
    ]);

    it('filtra las excepciones de la carta', function (array $filtros, int $cuantas) {
        $plato = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('producto')->insertGetId([
            'tenant_id' => $this->a->id, 'nombre' => 'Ceviche', 'categoria_id' => DB::table('categoria')->insertGetId(['tenant_id' => $this->a->id, 'nombre' => 'Fondos']),
        ]));
        $id = Marca::pedir('POST', "franquicias/$this->franquicia/excepciones", ['producto_id' => $plato, 'tipo' => 'no_se_ofrece'])->assertCreated()->json('id');
        mover('carta_maestra_excepcion', $id, ['autorizada_en' => '2026-12-10 15:00+00']);

        expect(filtrar("franquicias/$this->franquicia/excepciones", $filtros, 'id', 'Marca'))->toHaveCount($cuantas);
    })->with([
        'tipo' => [['tipo' => 'no_se_ofrece'], 1], 'otro tipo' => [['tipo' => 'precio'], 0], 'texto' => [['q' => 'cevi'], 1], 'otro texto' => [['q' => 'lomo'], 0],
        'desde' => [['desde' => '2026-12-11'], 0], 'hasta' => [['hasta' => '2026-12-10'], 1],
    ]);

    it('revisa las fechas', function (string $ruta) {
        revisarFechas(str_replace('N', (string) $this->franquicia, $ruta), 'Marca');
    })->with(['franquicias', 'franquicias/invitaciones', 'regalias', 'franquicias/N/excepciones']);
});
