<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pos\Domain\Permisos\RolDeFabrica;
use Tests\Acceso\Entrada;
use Tests\Reportes\Cuenta;

conDosEmpresas();

beforeEach(function () {
    Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Administrador);
    Entrada::persona($this->a->id, 'Sara', RolDeFabrica::Administrador, $this->a->localId);
    Entrada::persona($this->a->id, 'Coco', RolDeFabrica::Cocina, $this->a->localId);
});

function configurar(string $metodo, string $ruta, array $datos = [], string $quien = 'Ana'): TestResponse
{
    return test()->withToken(Entrada::token($quien))->json($metodo, "v1/$ruta", $datos, ['Idempotency-Key' => (string) Str::uuid()]);
}

function registrosDe(string $accion): array
{
    return Tenancy::ejecutarComo(test()->a->id, fn () => DB::table('auditoria')->where('accion', $accion)->orderBy('id')
        ->pluck('detalle')->map(fn (?string $detalle) => json_decode((string) $detalle, true))->all());
}

it('cambia el porcentaje del aviso de precio', function () {
    configurar('GET', 'configuracion/alerta-precio')->assertExactJson(['alerta_precio_bp' => 1000]);
    configurar('PATCH', 'configuracion/alerta-precio', ['alerta_precio_bp' => 1550])->assertExactJson(['alerta_precio_bp' => 1550]);
    configurar('PATCH', 'configuracion/alerta-precio', ['alerta_precio_bp' => 10001])->assertUnprocessable()->assertJsonStructure(['campos' => ['alerta_precio_bp']]);

    expect(registrosDe('alerta_precio.configurar'))->toEqual([['antes_bp' => 1000, 'despues_bp' => 1550]])
        ->and(Tenancy::ejecutarComo($this->b->id, fn () => DB::table('empresa')->where('id', $this->b->id)->value('alerta_precio_bp')))->toBe(1000);
});

it('guarda los datos de la empresa sin tocar el RUC', function () {
    configurar('PATCH', 'configuracion/empresa', ['nombre_comercial' => 'El Sabor', 'ruc' => '20999999999'])
        ->assertExactJson(['razon_social' => 'Pollería', 'nombre_comercial' => 'El Sabor']);
    configurar('PATCH', 'configuracion/empresa', ['razon_social' => null])->assertUnprocessable();
    configurar('GET', 'suscripcion')->assertJson(['ruc' => '20111111111', 'plan' => 'local', 'estado_suscripcion' => 'activa']);

    expect(registrosDe('configuracion.editar'))->toEqual([['antes' => ['nombre_comercial' => null], 'despues' => ['nombre_comercial' => 'El Sabor']]]);
});

it('guarda lo propio de cada local', function (string $seccion, array $deFabrica, array $cambio, array $invalido) {
    $local = ['local_id' => $this->a->localId];
    configurar('GET', "configuracion/$seccion?local_id={$this->a->localId}")->assertJson($deFabrica);
    configurar('PATCH', "configuracion/$seccion", [...$cambio, ...$local], 'Sara')->assertOk()->assertJson($cambio);
    configurar('PATCH', "configuracion/$seccion", [...$invalido, ...$local])->assertUnprocessable();
    configurar('PATCH', "configuracion/$seccion", $cambio)->assertUnprocessable();
    configurar('PATCH', "configuracion/$seccion", [...$cambio, 'local_id' => $this->b->localId])->assertUnprocessable();
    configurar('PATCH', "configuracion/$seccion", [...$cambio, ...$local], 'Coco')->assertForbidden();
})->with([
    'recargo' => ['recargo', ['recargo_consumo_bp' => 0], ['recargo_consumo_bp' => 1000, 'recargo_texto' => 'Recargo de 10%'], ['recargo_consumo_bp' => 1301]],
    'metas' => ['metas', ['meta_laboral_bp' => null, 'factor_popularidad_bp' => 7000, 'horas_sin_subir' => 12], ['meta_laboral_bp' => 2050, 'horas_sin_subir' => 6], ['horas_sin_subir' => 73]],
    'pedido desde la mesa' => ['canales', ['confirma_mozo' => true], ['confirma_mozo' => false], ['confirma_mozo' => 'tal vez']],
]);

it('solo quien administra toda la empresa cambia lo que es de todos', function () {
    configurar('PATCH', 'configuracion/alerta-precio', ['alerta_precio_bp' => 500], 'Sara')->assertForbidden();
    configurar('PATCH', 'personalizacion/colores', ['acento' => '#112233'], 'Sara')->assertForbidden();
    configurar('GET', 'auditoria', [], 'Coco')->assertForbidden();
});

it('crea un local, su caja, su ambiente, su mesa y su impresora', function () {
    $local = configurar('POST', 'locales', ['nombre' => 'Sur', 'tipo' => 'restaurante', 'direccion' => 'Av. Sur 1', 'codigo_sunat' => '0001', 'hora_corte' => '04:00'])
        ->assertCreated()->assertJson(['hora_corte' => '04:00', 'activo' => true])->json('id');
    $caja = configurar('POST', 'cajas', ['local_id' => $local, 'nombre' => 'Caja 1'])->assertCreated()->json('id');
    configurar('POST', 'ambientes', ['local_id' => $local, 'nombre' => 'Terraza', 'caja_id' => $this->a->cajaId])->assertUnprocessable();
    $ambiente = configurar('POST', 'ambientes', ['local_id' => $local, 'nombre' => 'Terraza', 'caja_id' => $caja])->assertCreated()->json('id');
    $mesa = ['ambiente_id' => $ambiente, 'numero' => 1, 'capacidad' => 4, 'forma' => 'redonda'];
    $creada = configurar('POST', 'mesas', $mesa)->assertCreated()->assertJson([...$mesa, 'ambiente' => 'Terraza'])->json('id');
    configurar('POST', 'mesas', $mesa)->assertConflict()->assertJsonPath('codigo', 'ya_existe');
    configurar('GET', "mesas?local_id=$local")->assertJsonCount(1, 'datos');
    configurar('POST', 'impresoras', ['local_id' => $local, 'nombre' => 'Barra', 'ip' => 'barra', 'puerto' => 9100, 'ancho_mm' => 80, 'uso' => 'comanda'])->assertUnprocessable();
    configurar('POST', 'impresoras', ['local_id' => $local, 'nombre' => 'Barra', 'ip' => '192.168.1.50', 'puerto' => 9100, 'ancho_mm' => 80, 'uso' => 'comanda'])->assertCreated();

    $motivo = ['motivo' => 'Cierre'];
    configurar('POST', "cajas/$caja/baja", $motivo)->assertJsonPath('codigo', 'caja_en_uso');
    configurar('POST', "ambientes/$ambiente/baja", $motivo)->assertJsonPath('codigo', 'ambiente_en_uso');
    configurar('POST', "mesas/$creada/baja", $motivo)->assertNoContent();
    configurar('POST', "ambientes/$ambiente/baja", $motivo)->assertNoContent();
    configurar('POST', "mesas/$creada/alta")->assertConflict()->assertJsonPath('codigo', 'esta_archivado');
    configurar('POST', "locales/$local/baja", $motivo)->assertNoContent();
    configurar('POST', "locales/{$this->a->localId}/baja", $motivo)->assertJsonPath('codigo', 'ultimo_local');
});

it('no archiva una mesa ni un local con una cuenta abierta', function () {
    configurar('POST', "mesas/{$this->a->mesaId}/baja", ['motivo' => 'x'])->assertJsonPath('codigo', 'mesa_en_uso');
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('local')->insert(['tenant_id' => $this->a->id, 'nombre' => 'Otro', 'direccion' => 'x']));
    configurar('POST', "locales/{$this->a->localId}/baja", ['motivo' => 'x'])->assertJsonPath('codigo', 'local_en_uso');
});

it('personaliza la marca y llega a la sesión de esa empresa', function () {
    $logo = 'data:image/png;base64,'.'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
    configurar('PATCH', 'personalizacion/marca', ['nombre' => 'El Sabor', 'logo_claro' => $logo, 'letra' => 'nunito'])->assertOk()->assertJson(['logo_claro' => $logo]);
    configurar('PATCH', 'personalizacion/colores', ['principal' => '#aa0000'])->assertOk();
    configurar('PATCH', 'personalizacion/marca', ['logo_claro' => null])->assertJson(['nombre' => 'El Sabor', 'logo_claro' => null]);
    configurar('GET', 'sesion', [], 'Coco')->assertJson(['ayuda_encendida' => true, 'marca' => ['nombre' => 'El Sabor', 'principal' => '#aa0000']]);

    expect(json_encode(registrosDe('personalizacion.editar')))->not->toContain('base64')
        ->and(Tenancy::ejecutarComo($this->b->id, fn () => DB::table('personalizacion')->count()))->toBe(0);
});

it('rechaza valores que no sirven para personalizar', function (string $seccion, array $datos) {
    configurar('PATCH', "personalizacion/$seccion", $datos)->assertUnprocessable();
})->with([
    'color con texto' => ['colores', ['principal' => 'red']],
    'imagen con código' => ['marca', ['logo_claro' => 'data:image/svg+xml;base64,AAAA']],
    'archivo que no es imagen' => ['marca', ['logo_claro' => 'data:image/png;base64,'.base64_encode('hola')]],
    'imagen de otra página' => ['marca', ['favicon' => 'https://ejemplo.com/a.png']],
    'imagen muy pesada' => ['marca', ['logo_claro' => 'data:image/png;base64,'.str_repeat('A', 410000)]],
    'prefijo en minúsculas' => ['documentos', ['prefijo_cotizacion' => 'cot']],
    'trato desconocido' => ['vocabulario', ['trato' => 'huésped']],
]);

it('muestra el historial con nombres, del más nuevo al más antiguo', function () {
    configurar('PATCH', 'configuracion/ayuda', ['ayuda_encendida' => false])->assertOk();
    $fila = configurar('GET', 'auditoria?q=ana')->assertOk()->json('datos.0');

    expect(array_keys($fila))->toBe(['id', 'accion', 'objeto_tipo', 'persona', 'local', 'creado_en'])
        ->and($fila['persona'])->toBe('Ana');
    configurar('GET', 'auditoria?q=nadie')->assertJsonCount(0, 'datos');
});

it('informa la tasa de la fecha elegida', function () {
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('empresa_regimen')->insert(['tenant_id' => $this->a->id, 'regimen' => 'restaurante_mype', 'vigente_desde' => '2026-01-01']));
    configurar('GET', 'tasas-impuesto?fecha=2026-12-31')->assertJson(['regimen' => 'restaurante_mype', 'igv_tasa_bp' => 1050, 'icbper_monto_cent' => 50, 'vigente_hasta' => '2026-12-31']);
    configurar('GET', 'tasas-impuesto?fecha=2027-01-01')->assertJson(['igv_tasa_bp' => 1500]);
    configurar('GET', 'tasas-impuesto?fecha=2025-01-01')->assertJson(['regimen' => null, 'igv_tasa_bp' => null]);
});

it('registra el régimen de impuestos desde una fecha', function () {
    $regimen = fn (string $regimen, string $desde, string $quien = 'Ana') => configurar('POST', 'configuracion/regimen', ['regimen' => $regimen, 'vigente_desde' => $desde], $quien);
    $regimen('restaurante_mype', '2026-01-01')->assertCreated()->assertJson(['regimen' => 'restaurante_mype', 'igv_tasa_bp' => 1050]);
    $regimen('general', '2027-03-01')->assertCreated()
        ->assertJson(['igv_tasa_bp' => 1800, 'regimenes' => [['regimen' => 'general', 'vigente_desde' => '2027-03-01'], ['regimen' => 'restaurante_mype', 'vigente_desde' => '2026-01-01']]]);
    configurar('GET', 'tasas-impuesto?fecha=2027-02-28')->assertJson(['igv_tasa_bp' => 1500]);

    $regimen('general', '2027-04-01')->assertUnprocessable()->assertJsonStructure(['campos' => ['regimen']]);
    $regimen('restaurante_mype', '2025-12-31')->assertUnprocessable()->assertJsonStructure(['campos' => ['vigente_desde']]);
    $regimen('nuevo_rus', '2027-01-01')->assertUnprocessable()->assertJsonStructure(['campos' => ['regimen']]);
    $regimen('general', '2027-01-01', 'Sara')->assertForbidden();

    expect(registrosDe('configuracion.registrar_regimen'))->toHaveCount(2)
        ->and(Tenancy::ejecutarComo($this->b->id, fn () => DB::table('empresa_regimen')->where('tenant_id', $this->b->id)->count()))->toBe(0);
});

it('corrige el régimen de una fecha solo si no hay comprobantes desde entonces', function () {
    $regimen = fn (string $regimen, string $desde) => configurar('POST', 'configuracion/regimen', ['regimen' => $regimen, 'vigente_desde' => $desde]);
    $regimen('general', '2026-01-01')->assertCreated();
    $regimen('restaurante_mype', '2026-01-01')->assertCreated()->assertJsonCount(1, 'regimenes');
    Tenancy::ejecutarComo($this->a->id, fn () => Cuenta::cobrada($this->a->localId, '2026-12-31', '2026-12-31 23:50:00-05')->comprobante('03', '2026-12-31 23:50:00-05', 1000, 105));
    $regimen('general', '2026-12-31')->assertUnprocessable()->assertJsonStructure(['campos' => ['vigente_desde']]);
    $regimen('general', '2027-01-01')->assertCreated();
});

it('quien administra un local maneja sus cajas, ambientes, mesas e impresoras', function () {
    $propio = ['local_id' => $this->a->localId];
    $motivo = ['motivo' => 'Cambio'];
    $caja = configurar('POST', 'cajas', [...$propio, 'nombre' => 'Caja 9'], 'Sara')->assertCreated()->json('id');
    $ambiente = configurar('POST', 'ambientes', [...$propio, 'nombre' => 'Patio', 'caja_id' => $caja], 'Sara')->assertCreated()->json('id');
    $mesa = configurar('POST', 'mesas', ['ambiente_id' => $ambiente, 'numero' => 7, 'capacidad' => 2, 'forma' => 'redonda'], 'Sara')->assertCreated()->json('id');
    $impresora = configurar('POST', 'impresoras', [...$propio, 'nombre' => 'Patio', 'ip' => '10.0.0.5', 'puerto' => 9100, 'ancho_mm' => 80, 'uso' => 'comanda'], 'Sara')->assertCreated()->json('id');

    foreach (["impresoras/$impresora", "mesas/$mesa", "ambientes/$ambiente", "cajas/$caja"] as $ruta) {
        [$lista] = explode('/', $ruta);
        configurar('GET', "$lista?local_id={$this->a->localId}", [], 'Sara')->assertOk();
        configurar('GET', $lista, [], 'Sara')->assertForbidden();
        configurar('GET', $ruta, [], 'Sara')->assertOk();
        configurar('PATCH', $ruta, $lista === 'mesas' ? ['capacidad' => 6] : ['nombre' => 'Otro'], 'Sara')->assertOk();
        configurar('POST', "$ruta/baja", $motivo, 'Sara')->assertNoContent();
    }
    configurar('POST', "cajas/$caja/alta", [], 'Sara')->assertNoContent();
    expect(Tenancy::ejecutarComo($this->a->id, fn () => DB::table('auditoria')->where('objeto_tipo', 'mesa')->distinct()->pluck('local_id')->all()))->toBe([$this->a->localId]);
});

it('quien administra un local no toca los demás', function () {
    $otro = configurar('POST', 'locales', ['nombre' => 'Sur', 'tipo' => 'restaurante', 'direccion' => 'x', 'codigo_sunat' => '0001', 'hora_corte' => '04:00'])->json('id');
    $caja = configurar('POST', 'cajas', ['local_id' => $otro, 'nombre' => 'Caja 1'])->json('id');
    $ambiente = configurar('POST', 'ambientes', ['local_id' => $otro, 'nombre' => 'Sala', 'caja_id' => $caja])->json('id');
    $mesa = ['ambiente_id' => $ambiente, 'numero' => 1, 'capacidad' => 4, 'forma' => 'cuadrada'];
    $creada = configurar('POST', 'mesas', $mesa)->assertCreated()->json('id');
    $impresora = configurar('POST', 'impresoras', ['local_id' => $otro, 'nombre' => 'Sur', 'ip' => '10.0.0.6', 'puerto' => 9100, 'ancho_mm' => 80, 'uso' => 'comanda'])->json('id');

    foreach (["cajas/$caja", "ambientes/$ambiente", "mesas/$creada", "impresoras/$impresora"] as $ruta) {
        [$lista] = explode('/', $ruta);
        configurar('GET', "$lista?local_id=$otro", [], 'Sara')->assertForbidden();
        configurar('GET', $ruta, [], 'Sara')->assertForbidden();
        configurar('PATCH', $ruta, ['nombre' => 'Mío'], 'Sara')->assertForbidden();
        configurar('POST', "$ruta/baja", ['motivo' => 'x'], 'Sara')->assertForbidden();
        configurar('POST', "$ruta/alta", [], 'Sara')->assertForbidden();
    }
    configurar('POST', 'cajas', ['local_id' => $otro, 'nombre' => 'Caja 2'], 'Sara')->assertForbidden();
    configurar('POST', 'mesas', [...$mesa, 'numero' => 2, 'local_id' => $this->a->localId], 'Sara')->assertForbidden();
    configurar('PATCH', "mesas/{$this->a->mesaId}", ['ambiente_id' => $ambiente], 'Sara')->assertUnprocessable()->assertJsonStructure(['campos' => ['ambiente_id']]);
    configurar('POST', 'mesas', [...$mesa, 'ambiente_id' => $this->b->ambienteId])->assertUnprocessable()->assertJsonPath('codigo', 'relacion_invalida');
    configurar('POST', 'mesas', [...$mesa, 'ambiente_id' => null])->assertUnprocessable()->assertJsonStructure(['campos' => ['ambiente_id']]);
    configurar('PATCH', "locales/{$this->a->localId}", ['nombre' => 'Mío'], 'Sara')->assertForbidden();
});

it('la sesión distingue lo de un local de lo de toda la empresa', function () {
    $sara = configurar('GET', 'sesion', [], 'Sara')->assertJson(['toda_la_empresa' => false, 'capacidades_de_empresa' => []]);
    expect($sara->json('capacidades'))->toContain('configuracion.editar');
    $ana = configurar('GET', 'sesion')->assertJson(['toda_la_empresa' => true]);
    expect($ana->json('capacidades_de_empresa'))->toContain('configuracion.editar');
});
