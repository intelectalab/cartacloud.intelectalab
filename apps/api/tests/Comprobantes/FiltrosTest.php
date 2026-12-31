<?php

use Core\Sunat\Envio\MotivoDeFallo;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\RolDeFabrica;
use Tests\Acceso\Entrada;
use Tests\Comprobantes\Local;
use Tests\Comprobantes\SunatFalsa;
use Tests\Dispositivos\EquipoDePrueba;

conDosEmpresas();

beforeEach(function () {
    $this->travelTo(now('UTC')->startOfDay()->addDays(5)->setTime(18, 0));
    $this->hoy = now('UTC')->toImmutable();
    $this->local = Local::abrir($this->a);
    $this->boleta = $this->local->vender();
    $this->factura = $this->local->vender('01');
    $this->poner = fn (string $id, array $cambios) => $this->local->dentro(fn () => DB::table('comprobante')->where('id', $id)->update($cambios));
    $this->hallar = fn (array $filtros = [], string $ruta = 'comprobantes'): array => collect($this->local->api(
        "$ruta?".http_build_query(['local_id' => $this->a->localId, 'desde' => $this->hoy->subDays(10)->toDateString(), ...$filtros]), metodo: 'GET',
    )->assertOk()->json('datos'))->pluck('id')->sort()->values()->all();
    $this->informar = fn (array $operaciones, array $cola = []) => $this->withToken($this->local->equipo->token)->postJson('v1/sync/carga', [
        'hora_dispositivo' => now('UTC')->toIso8601ZuluString('millisecond'), 'operaciones' => $operaciones, ...$cola,
    ]);
    $this->par = collect([$this->boleta, $this->factura])->sort()->values()->all();
});

it('cada filtro revisa toda la lista en el servidor', function (Closure $filtro) {
    ($this->poner)($this->boleta, ['importe_total_cent' => 5000, 'emitido_en' => $this->hoy->subDays(3)]);
    ($this->poner)($this->factura, ['estado' => 'rechazado']);

    expect(($this->hallar)())->toBe($this->par)
        ->and(($this->hallar)([...$filtro->call($this), 'limite' => 1]))->toBe([$this->factura]);
})->with([
    'estado' => [fn () => ['estado' => 'rechazado']],
    'tipo' => [fn () => ['tipo' => '01']],
    'desde' => [fn () => ['desde' => $this->hoy->subDays(2)->toDateString()]],
    'importe desde' => [fn () => ['importe_desde' => 5001]],
    'número' => [fn () => ['q' => 'F001-1']],
    'cliente' => [fn () => ['q' => 'cliente s.a']],
    'documento' => [fn () => ['q' => '20131312955']],
]);

it('los límites superiores incluyen su propio valor', function () {
    ($this->poner)($this->boleta, ['importe_total_cent' => 5000, 'emitido_en' => $this->hoy->subDays(3)]);

    expect(($this->hallar)(['importe_hasta' => 5000]))->toBe([$this->boleta])
        ->and(($this->hallar)(['hasta' => $this->hoy->subDays(3)->toDateString()]))->toBe([$this->boleta])
        ->and(($this->hallar)(['estado' => 'emitido', 'tipo' => '03', 'importe_desde' => 5000, 'importe_hasta' => 5000]))->toBe([$this->boleta]);
});

it('filtra por caja sin mostrar la de otra empresa', function () {
    $caja = $this->local->fila($this->boleta)->serie_id;
    $caja = $this->local->dentro(fn () => DB::table('serie_comprobante')->where('id', $caja)->value('caja_id'));

    expect(($this->hallar)(['caja_id' => $caja]))->toBe($this->par)
        ->and(($this->hallar)(['caja_id' => $this->b->cajaId]))->toBe([]);
});

it('avisa si un filtro no sirve', function (string $filtro, string $valor) {
    $this->local->api("comprobantes?local_id={$this->a->localId}&$filtro=$valor", metodo: 'GET')->assertUnprocessable()->assertJsonPath("campos.$filtro", fn ($texto) => $texto !== null);
})->with([['estado', 'otro'], ['tipo', '99'], ['desde', '31-12-2026'], ['hasta', 'ayer'], ['caja_id', 'uno'], ['importe_desde', '-5'], ['importe_hasta', '1.5']]);

it('cuenta los comprobantes del periodo por estado', function () {
    ($this->poner)($this->factura, ['estado' => 'aceptado']);
    $contar = fn (string $desde) => $this->local->api("comprobantes/resumen?local_id={$this->a->localId}&desde=$desde", metodo: 'GET')->assertOk()->json();

    expect($contar($this->hoy->toDateString()))->toBe(['total' => 2, 'por_estado' => ['emitido' => 1, 'enviado' => 0, 'aceptado' => 1, 'observado' => 0, 'rechazado' => 0, 'baja' => 0]])
        ->and($contar($this->hoy->addDay()->toDateString())['total'])->toBe(0);
});

it('necesitan atención los rechazados, los observados del periodo y los que siguen sin respuesta', function () {
    $atencion = fn (array $filtros = []) => ($this->hallar)($filtros, 'comprobantes/por-atender');
    expect($atencion())->toBe([]);

    ($this->poner)($this->factura, ['estado' => 'rechazado', 'emitido_en' => $this->hoy->subDays(40)]);
    ($this->poner)($this->boleta, ['estado' => 'observado']);
    expect($atencion())->toBe($this->par)
        ->and($atencion(['desde' => $this->hoy->addDay()->toDateString()]))->toBe([$this->factura]);

    ($this->poner)($this->boleta, ['estado' => 'emitido', 'envio_detenido' => 'original_no_vale']);
    expect($atencion())->toBe([$this->factura]);
    ($this->poner)($this->boleta, ['envio_detenido' => 'contenido']);
    expect($atencion())->toBe($this->par);

    $fila = collect($this->local->api("comprobantes/por-atender?local_id={$this->a->localId}", metodo: 'GET')->json('datos'))->firstWhere('id', $this->boleta);
    expect($fila)->toMatchArray(['que_paso' => 'No se envió porque uno de sus datos no es correcto.', 'que_hacer' => 'Corrige el dato y vuelve a enviarlo.', 'mensaje' => null])
        ->and($fila['local'])->not->toBeNull();
});

it('un envío que falla necesita atención y deja de necesitarla cuando SUNAT acepta', function () {
    $sunat = SunatFalsa::encender();
    $this->local->conCertificado();
    $sunat->respuestas = [SunatFalsa::fallo(MotivoDeFallo::Tiempo)];
    Local::enviar();
    expect(($this->hallar)(['desde' => $this->hoy->addDay()->toDateString()], 'comprobantes/por-atender'))->toBe([$this->factura]);

    $this->travel(2)->minutes();
    Local::enviar();
    expect(($this->hallar)([], 'comprobantes/por-atender'))->toBe([]);
});

it('una factura rechazada deja de necesitar atención cuando se emite otra', function () {
    ($this->poner)($this->factura, ['estado' => 'rechazado']);
    $venta = $this->local->fila($this->factura)->venta_id;
    $this->travel(5)->minutes();
    $nueva = $this->local->api('comprobantes', ['local_id' => $this->a->localId, 'venta_id' => $venta, 'tipo' => '01', 'cliente' => Local::CLIENTE])->assertCreated()->json('id');

    expect($nueva)->not->toBe($this->factura)->and(($this->hallar)([], 'comprobantes/por-atender'))->toBe([]);
});

it('las cifras y lo pendiente respetan el permiso y la empresa', function () {
    ($this->poner)($this->factura, ['estado' => 'rechazado']);
    Entrada::persona($this->b->id, 'Beto', RolDeFabrica::Dueno);
    Entrada::persona($this->a->id, 'Marta', RolDeFabrica::Mozo);
    foreach (['resumen', 'por-atender'] as $ruta) {
        EquipoDePrueba::enElPanel('Marta', "comprobantes/$ruta?local_id={$this->a->localId}", metodo: 'GET')->assertForbidden();
    }
    expect(EquipoDePrueba::enElPanel('Beto', 'comprobantes/por-atender', metodo: 'GET')->assertOk()->json('datos'))->toBe([])
        ->and(EquipoDePrueba::enElPanel('Beto', 'comprobantes/resumen', metodo: 'GET')->assertOk()->json('total'))->toBe(0);
});

it('la caja informa cuántas operaciones le faltan subir', function () {
    $ver = fn () => collect($this->local->api("reportes/cajas?local_id={$this->a->localId}", metodo: 'GET')->assertOk()->json('datos'))->firstWhere('equipo', '!=', null);
    expect($ver())->toMatchArray(['sin_subir' => null, 'sin_subir_en' => null]);

    ($this->informar)([], ['en_cola' => 7])->assertOk();
    expect($ver())->toMatchArray(['sin_subir' => 7, 'sin_subir_en' => $this->hoy->toIso8601ZuluString()]);

    ($this->informar)([$this->local->equipo->operacion('turno.desconocido', [])], ['en_cola' => 5])->assertOk();
    expect($ver()['sin_subir'])->toBe(4);

    ($this->informar)([])->assertOk();
    expect($ver()['sin_subir'])->toBe(4);
    ($this->informar)([], ['en_cola' => -1])->assertUnprocessable();
});
