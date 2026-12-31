<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Tests\Costeo\Servidor\Api\CostosPorApi;

conDosEmpresas();

beforeEach(function () {
    CostosPorApi::equipo($this->a);
    Tenancy::ejecutarComo($this->a->id, function () {
        $poner = fn (string $tabla, array $datos): int => DB::table($tabla)->insertGetId(['tenant_id' => $this->a->id, ...$datos]);
        DB::table('local')->where('id', $this->a->localId)->update(['hora_corte' => '05:00', 'recargo_consumo_bp' => 1000]);
        $poner('area_preparacion', ['local_id' => $this->a->localId, 'nombre' => 'Parrilla', 'umbral_alerta_seg' => 300]);
        $poner('area_preparacion', ['local_id' => $this->a->localId, 'nombre' => 'Cerrada', 'activa' => false]);
        $poner('impresora', ['local_id' => $this->a->localId, 'nombre' => 'Barra', 'ip' => '192.168.1.50', 'uso' => 'ambos']);
        $poner('serie_comprobante', ['caja_id' => $this->a->cajaId, 'tipo' => '03', 'serie' => 'B001']);
        $plato = $poner('producto', ['nombre' => 'Lomo', 'categoria_id' => $poner('categoria', ['nombre' => 'Fondos'])]);
        $lista = $poner('lista_precio', ['nombre' => 'Centro', 'local_id' => $this->a->localId]);
        foreach ([['2026-01-01', 3000], ['2026-02-01', 3500], ['2099-01-01', 4000]] as [$desde, $precio]) {
            $poner('precio', ['lista_precio_id' => $lista, 'producto_id' => $plato, 'precio_cent' => $precio, 'vigente_desde' => $desde]);
        }
    });
});

it('muestra qué copia y copia solo eso', function () {
    $ruta = "locales/{$this->a->localId}/copia";
    CostosPorApi::pedir('GET', $ruta)->assertOk()->assertJson([
        'local' => 'Centro', 'areas' => ['Parrilla'], 'listas' => [['nombre' => 'Centro', 'precios' => 2]], 'platos' => 1, 'categorias' => 1,
        'ajustes' => ['hora_corte' => '05:00', 'recargo_consumo_bp' => 1000],
    ]);
    $id = CostosPorApi::pedir('POST', $ruta, ['nombre' => 'Miraflores', 'direccion' => 'Av. Larco 1', 'codigo_sunat' => '0002'])->assertCreated()->json('id');

    Tenancy::ejecutarComo($this->a->id, function () use ($id) {
        $local = DB::table('local')->find($id);
        expect([$local->clonado_de_local_id, substr($local->hora_corte, 0, 5), $local->recargo_consumo_bp, $local->codigo_sunat])->toBe([$this->a->localId, '05:00', 1000, '0002']);
        $area = DB::table('area_preparacion')->where('local_id', $id)->get();
        expect($area)->toHaveCount(1)->and($area[0]->umbral_alerta_seg)->toBe(300)->and(DB::table('area_preparacion')->where('id', $area[0]->copiada_de_id)->value('local_id'))->toBe($this->a->localId);
        expect(DB::table('precio')->whereIn('lista_precio_id', DB::table('lista_precio')->where('local_id', $id)->select('id'))->orderBy('precio_cent')->pluck('precio_cent')->all())->toBe([3500, 4000]);
        foreach (['caja', 'impresora', 'ambiente', 'usuario_local'] as $tabla) {
            expect(DB::table($tabla)->where('local_id', $id)->count())->toBe(0, $tabla);
        }
        expect(DB::table('serie_comprobante')->count())->toBe(1);
    });
    expect(CostosPorApi::bitacora('local.copiar'))->toBe(['local.copiar']);
});

it('solo quien configura la empresa copia un local', function () {
    foreach (['Sara', 'Nora'] as $quien) {
        CostosPorApi::pedir('GET', "locales/{$this->a->localId}/copia", quien: $quien)->assertForbidden();
    }
    CostosPorApi::pedir('GET', "locales/{$this->b->localId}/copia")->assertNotFound();
});
