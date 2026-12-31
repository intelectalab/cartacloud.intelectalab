<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Configuracion\Personalizacion;
use Tests\Acceso\Entrada;
use Tests\Carta\CartaDePrueba;
use Tests\Clientes\ClientesDePrueba as Clientes;

conDosEmpresas();

beforeEach(function () {
    $this->travelTo('2027-01-04 15:00:00+00');
    Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    Entrada::persona($this->a->id, 'Luz', RolDeFabrica::Administrador, $this->a->localId);
    Entrada::persona($this->a->id, 'Coco', RolDeFabrica::Cocina, $this->a->localId);
    $this->carta = CartaDePrueba::crear($this->a);
    $this->ajeno = Clientes::crear($this->b, Entrada::persona($this->b->id, 'Beto', RolDeFabrica::Dueno));
    $this->norte = Tenancy::ejecutarComo($this->a->id, function (): int {
        DB::table('empresa_regimen')->insertOrIgnore(['tenant_id' => $this->a->id, 'regimen' => 'general', 'vigente_desde' => '2026-01-01']);

        return DB::table('local')->insertGetId(['tenant_id' => $this->a->id, 'nombre' => 'Norte', 'direccion' => 'Av. 2']);
    });
});

function eventoNuevo(array $cambios = []): array
{
    return ['local_id' => test()->a->localId, 'cliente_nombre' => 'Rosa Quispe', 'tipo_evento' => 'Boda', 'personas' => 100, 'fecha_evento' => '2027-02-20T20:00:00-05:00', 'vigente_hasta' => '2027-01-31', 'ambiente_id' => test()->a->ambienteId, ...$cambios];
}

function eventoConfirmado(array $cambios = []): int
{
    $id = Clientes::pedir('POST', 'cotizaciones', eventoNuevo($cambios))->assertCreated()->json('id');
    Clientes::pedir('POST', "cotizaciones/$id/cargos", ['concepto' => 'mozos', 'monto_cent' => 118000, 'costo_cent' => 60000])->assertCreated();
    Clientes::pedir('POST', "cotizaciones/$id/estado", ['estado' => 'enviada'])->assertOk();
    Clientes::pedir('POST', "cotizaciones/$id/estado", ['estado' => 'confirmada'])->assertOk();

    return $id;
}

it('usa el código que eligió la empresa solo en las nuevas', function () {
    $primera = Clientes::pedir('POST', 'cotizaciones', eventoNuevo())->assertCreated()->assertJsonPath('estado', 'borrador')->json();
    Tenancy::ejecutarComo($this->a->id, fn () => Personalizacion::query()->create(['seccion' => 'documentos', 'valores' => ['prefijo_cotizacion' => 'EVE', 'pie_documento' => 'Gracias']]));
    $segunda = Clientes::pedir('POST', 'cotizaciones', eventoNuevo())->assertCreated()->json();

    expect($primera['codigo'])->toBe('COT-0001')->and($segunda['codigo'])->toBe('EVE-0002')->and($primera['fecha_evento'])->toStartWith('2027-02-21T01:00:00');
    Clientes::pedir('GET', "cotizaciones/{$primera['id']}/documento")->assertOk()->assertJsonPath('codigo', 'COT-0001')->assertJsonPath('pie', 'Gracias')->assertJsonMissingPath('costos');
});

it('calcula el total y el margen con lo cotizado', function () {
    $id = Clientes::pedir('POST', 'cotizaciones', eventoNuevo())->json('id');
    Clientes::pedir('POST', "cotizaciones/$id/lineas", ['descripcion' => 'Buffet criollo', 'cantidad_mil' => 100000, 'precio_unit_cent' => 5900, 'costo_unit_mc' => 2000000])->assertCreated();
    $cotizada = Clientes::pedir('POST', "cotizaciones/$id/cargos", ['concepto' => 'mozos', 'monto_cent' => 118000, 'costo_cent' => 60000])->assertCreated()
        ->assertJsonPath('total_cent', 708000)->assertJsonPath('por_persona_cent', 7080)->assertJsonPath('costos.proyectado_cent', 260000)->assertJsonPath('costos.ganancia_proyectada_cent', 340000)->json();
    Clientes::pedir('PATCH', "cotizaciones/$id/lineas/{$cotizada['lineas'][0]['id']}", ['cantidad_mil' => 50000])->assertOk()->assertJsonPath('total_cent', 413000);
    Clientes::pedir('POST', "cotizaciones/$id/cargos/{$cotizada['cargos'][0]['id']}/retiro")->assertOk()->assertJsonPath('total_cent', 295000)->assertJsonPath('cargos', []);

    Clientes::pedir('POST', "cotizaciones/$id/lineas", ['producto_id' => $this->carta['productoId'], 'cantidad_mil' => 1000, 'precio_unit_cent' => 3500])->assertCreated()
        ->assertJsonPath('lineas.1.descripcion', 'Lomo saltado')->assertJsonPath('costos.platos_sin_costo', 1)->assertJsonPath('costos.margen_proyectado_bp', null);
    Clientes::pedir('GET', "cotizaciones/$id/platos")->assertOk()->assertJsonPath('datos.0.producto_id', $this->carta['productoId']);
    Clientes::pedir('POST', "cotizaciones/$id/lineas", ['cantidad_mil' => 1000, 'precio_unit_cent' => 3500])->assertUnprocessable();
});

it('avanza paso a paso y no se cambia después de enviarla', function () {
    $id = Clientes::pedir('POST', 'cotizaciones', eventoNuevo())->json('id');
    $estado = fn (string $nuevo, array $datos = []) => Clientes::pedir('POST', "cotizaciones/$id/estado", ['estado' => $nuevo, ...$datos]);
    $estado('enviada')->assertConflict()->assertJsonPath('codigo', 'cotizacion_sin_contenido');
    Clientes::pedir('POST', "cotizaciones/$id/cargos", ['concepto' => 'alquiler', 'monto_cent' => 118000]);
    $estado('confirmada')->assertConflict();
    $estado('enviada')->assertOk();
    Clientes::pedir('PATCH', "cotizaciones/$id", ['personas' => 5])->assertConflict()->assertJsonPath('codigo', 'cotizacion_no_editable');
    Clientes::pedir('POST', "cotizaciones/$id/cargos", ['concepto' => 'otro', 'monto_cent' => 1])->assertConflict();
    $estado('confirmada')->assertOk()->assertJsonPath('puede_pasar_a', ['cancelada']);
    $estado('cerrada')->assertConflict()->assertJsonPath('codigo', 'evento_pendiente');
    $this->travelTo('2027-02-21 15:00:00+00');
    $estado('cerrada', ['costo_real_cent' => 40000])->assertOk()->assertJsonPath('costos.ganancia_real_cent', 60000)->assertJsonPath('puede_pasar_a', []);
    Clientes::pedir('GET', 'reportes/eventos')->assertOk()->assertJson(['cartera_cent' => 0, 'tasa_cierre_bp' => 10000, 'margen_real_bp' => 6000])->assertJsonPath('por_tipo.0.total_cent', 118000);
});

it('muestra el margen cotizado y el real en la lista, por tipo y avisa lo que costó de más', function () {
    $id = eventoConfirmado();
    $otro = eventoConfirmado(['tipo_evento' => 'Cumpleaños', 'fecha_evento' => '2027-02-19T20:00:00-05:00']);
    $this->travelTo('2027-02-21 15:00:00+00');
    Clientes::pedir('POST', "cotizaciones/$id/estado", ['estado' => 'cerrada', 'costo_real_cent' => 75000])->assertOk();
    Clientes::pedir('POST', "cotizaciones/$otro/estado", ['estado' => 'cerrada', 'costo_real_cent' => 60000])->assertOk();
    $lista = fn (string $quien) => Clientes::pedir('GET', "cotizaciones?local_id={$this->a->localId}", [], $quien)->assertOk()->json('datos');
    $reporte = fn (string $quien) => Clientes::pedir('GET', "reportes/eventos?local_id={$this->a->localId}", [], $quien)->assertOk()->json();

    expect(array_column($lista('Ana'), 'margen_real_bp', 'id'))->toBe([$otro => 4000, $id => 2500])->and(array_column($lista('Ana'), 'margen_cotizado_bp'))->toBe([4000, 4000])
        ->and(array_column($reporte('Ana')['por_tipo'], 'margen_real_bp', 'tipo'))->toEqualCanonicalizing(['Boda' => 2500, 'Cumpleaños' => 4000])
        ->and($reporte('Ana')['sobre_costo'])->toHaveCount(1)
        ->and($reporte('Ana')['sobre_costo'][0])->toMatchArray(['id' => $id, 'proyectado_cent' => 60000, 'real_cent' => 75000, 'exceso_bp' => 2500]);

    Entrada::persona($this->a->id, 'Rita', RolDeFabrica::Administrador, $this->a->localId);
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('rol_capacidad')->where('capacidad', 'receta.ver_costo')->update(['retirada_en' => now(), 'retirada_motivo' => 'Prueba']));
    expect(array_column($lista('Rita'), 'margen_real_bp'))->toBe([null, null])->and(array_column($lista('Rita'), 'margen_cotizado_bp'))->toBe([null, null])
        ->and($reporte('Rita'))->toMatchArray(['margen_real_bp' => null, 'sobre_costo' => []])->and(array_column($reporte('Rita')['por_tipo'], 'margen_real_bp'))->toBe([null, null]);
});

it('filtra las cotizaciones por fecha del evento, tipo, ambiente e importe', function () {
    $boda = eventoConfirmado();
    $cumple = Clientes::pedir('POST', 'cotizaciones', eventoNuevo(['tipo_evento' => 'Cumpleaños', 'fecha_evento' => '2027-03-10T20:00:00-05:00', 'ambiente_id' => null]))->json('id');
    $ids = fn (string $filtro) => Clientes::pedir('GET', "cotizaciones?$filtro")->assertOk()->json('datos.*.id');

    expect($ids('desde=2027-02-20&hasta=2027-02-20'))->toBe([$boda])->and($ids('desde=2027-02-21'))->toBe([$cumple])
        ->and($ids('tipo_evento=boda'))->toBe([$boda])->and($ids("ambiente_id={$this->a->ambienteId}"))->toBe([$boda])
        ->and($ids('importe_desde=100000'))->toBe([$boda])->and($ids('importe_hasta=100000'))->toBe([$cumple]);
    Clientes::pedir('GET', 'cotizaciones?desde=x')->assertUnprocessable();
});

it('vence sola y vuelve a borrador', function () {
    $id = Clientes::pedir('POST', 'cotizaciones', eventoNuevo())->json('id');
    Clientes::pedir('POST', "cotizaciones/$id/cargos", ['concepto' => 'otro', 'monto_cent' => 1000]);
    Clientes::pedir('POST', "cotizaciones/$id/estado", ['estado' => 'enviada'])->assertOk();
    $this->travelTo('2027-02-02 15:00:00+00');
    Clientes::pedir('GET', "cotizaciones/$id")->assertJsonPath('estado', 'vencida');
    Clientes::pedir('GET', 'cotizaciones?estado=vencida')->assertJsonCount(1, 'datos');
    Clientes::pedir('GET', 'cotizaciones?estado=enviada')->assertJsonCount(0, 'datos');
    Clientes::pedir('POST', "cotizaciones/$id/estado", ['estado' => 'confirmada'])->assertConflict()->assertJsonPath('codigo', 'cotizacion_vencida');
    Clientes::pedir('POST', "cotizaciones/$id/estado", ['estado' => 'borrador'])->assertOk();
});

it('el adelanto separa el ambiente y la fecha', function () {
    $id = eventoConfirmado();
    $otro = eventoConfirmado(['fecha_evento' => '2027-02-20T23:00:00-05:00']);
    $adelanto = ['monto_cent' => 50000, 'forma' => 'yape', 'comprobante' => 'B001-15'];
    $guardado = Clientes::pedir('POST', "cotizaciones/$id/adelantos", $adelanto)->assertCreated()->assertJsonPath('adelantado_cent', 50000)->assertJsonPath('saldo_cent', 68000)->json('adelantos.0.id');
    Clientes::pedir('POST', "cotizaciones/$id/adelantos", [...$adelanto, 'monto_cent' => 68001])->assertConflict()->assertJsonPath('codigo', 'adelanto_excedido');
    Clientes::pedir('POST', "cotizaciones/$otro/adelantos", $adelanto)->assertConflict()->assertJsonPath('codigo', 'ambiente_ocupado');
    Clientes::pedir('PATCH', "cotizaciones/$otro", ['fecha_evento' => '2027-02-21T20:00:00-05:00'])->assertOk();
    Clientes::pedir('POST', "cotizaciones/$otro/adelantos", $adelanto)->assertCreated();
    Clientes::pedir('PATCH', "cotizaciones/$id", ['fecha_evento' => '2027-02-21T21:00:00-05:00'])->assertConflict();
    Clientes::pedir('POST', "cotizaciones/$id/adelantos/$guardado/anulacion", ['motivo' => 'Error'])->assertOk()->assertJsonPath('adelantado_cent', 0);

    $reservas = fn () => Tenancy::ejecutarComo($this->a->id, fn () => DB::table('reserva')->orderBy('id')->pluck('estado')->all());
    expect($reservas())->toBe(['cancelada', 'confirmada']);
    Clientes::pedir('POST', "cotizaciones/$otro/estado", ['estado' => 'cancelada'])->assertUnprocessable();
    Clientes::pedir('POST', "cotizaciones/$otro/estado", ['estado' => 'cancelada', 'motivo' => 'Cambió de planes'])->assertOk();
    expect($reservas())->toBe(['cancelada', 'cancelada']);
});

it('cada persona administra solo los eventos de su local', function () {
    $propia = Clientes::pedir('POST', 'cotizaciones', eventoNuevo(), 'Luz')->assertCreated()->json('id');
    $norte = Clientes::pedir('POST', 'cotizaciones', eventoNuevo(['local_id' => $this->norte, 'ambiente_id' => null]))->assertCreated()->json('id');
    Clientes::pedir('POST', 'cotizaciones', eventoNuevo(['local_id' => $this->norte, 'ambiente_id' => null]), 'Luz')->assertForbidden();
    Clientes::pedir('GET', 'cotizaciones', [], 'Luz')->assertForbidden();
    Clientes::pedir('GET', "cotizaciones?local_id={$this->a->localId}", [], 'Luz')->assertOk()->assertJsonPath('datos.*.id', [$propia]);
    foreach (['', '/platos', '/documento'] as $parte) {
        Clientes::pedir('GET', "cotizaciones/$norte$parte", [], 'Luz')->assertForbidden();
        Clientes::pedir('GET', "cotizaciones/$propia$parte", [], 'Coco')->assertForbidden();
    }
    Clientes::pedir('PATCH', "cotizaciones/$norte", ['personas' => 1], 'Luz')->assertForbidden();
    Clientes::pedir('POST', "cotizaciones/$norte/estado", ['estado' => 'cancelada', 'motivo' => 'x'], 'Luz')->assertForbidden();
    Clientes::pedir('GET', 'reportes/eventos', [], 'Luz')->assertForbidden();
    $cliente = Clientes::pedir('POST', 'clientes', ['nombre' => 'Rosa'])->json('id');
    Clientes::pedir('PATCH', "cotizaciones/$propia", ['cliente_id' => $cliente], 'Luz')->assertForbidden();
    Clientes::pedir('PATCH', "cotizaciones/$propia", ['cliente_id' => $cliente])->assertOk();
});

it('no alcanza a las cotizaciones de otra empresa', function () {
    $ajena = $this->ajeno['cotizacionId'];
    Clientes::pedir('PATCH', "cotizaciones/$ajena", ['personas' => 1])->assertNotFound();
    Clientes::pedir('POST', "cotizaciones/$ajena/lineas", ['descripcion' => 'X', 'cantidad_mil' => 1000, 'precio_unit_cent' => 1])->assertNotFound();
    Clientes::pedir('POST', 'cotizaciones', eventoNuevo(['cliente_id' => $this->ajeno['clienteId']]))->assertUnprocessable()->assertJsonPath('codigo', 'relacion_invalida');
    Clientes::pedir('POST', 'cotizaciones', eventoNuevo(['ambiente_id' => $this->b->ambienteId]))->assertUnprocessable();
    $propia = Clientes::pedir('POST', 'cotizaciones', eventoNuevo())->json('id');
    $productoAjeno = CartaDePrueba::crear($this->b)['productoId'];
    Clientes::pedir('POST', "cotizaciones/$propia/lineas", ['producto_id' => $productoAjeno, 'cantidad_mil' => 1000, 'precio_unit_cent' => 1])->assertUnprocessable();
});
