<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Configuracion\Impresora;
use Tests\Acceso\Entrada;
use Tests\Carta\CartaDePrueba;
use Tests\Dispositivos\EquipoDePrueba;
use Tests\Nodo\NodoDePrueba;

conDosEmpresas();

beforeEach(function () {
    $this->ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    Entrada::persona($this->b->id, 'Beto', RolDeFabrica::Dueno);
    $this->mozo = Entrada::persona($this->a->id, 'Memo', RolDeFabrica::Mozo, $this->a->localId);
    $this->areaId = CartaDePrueba::crear($this->a)['areaId'];
});

function impresoraDeA(array $cambios = []): int
{
    return Tenancy::ejecutarComo(test()->a->id, fn () => Impresora::query()->create([
        'local_id' => test()->a->localId, 'nombre' => 'Cocina', 'ip' => '192.168.1.50', 'uso' => 'comanda', ...$cambios,
    ])->id);
}

function nodoEnElPanel(): array
{
    return EquipoDePrueba::enElPanel('Ana', 'nodos', metodo: 'GET')->assertOk()->json('datos.0');
}

function pedirPrueba(int $impresora): array
{
    return EquipoDePrueba::enElPanel('Ana', "impresoras/$impresora/prueba")->assertStatus(201)->json();
}

function verPrueba(int $impresora): ?array
{
    return EquipoDePrueba::enElPanel('Ana', "impresoras/$impresora/prueba", metodo: 'GET')->assertOk()->json('prueba');
}

it('registra el programa del local con un código de un solo uso', function () {
    expect(nodoEnElPanel())->toMatchArray(['local_id' => $this->a->localId, 'nodo' => null, 'codigo_vence_en' => null]);
    $codigo = NodoDePrueba::codigo($this->a);
    expect(nodoEnElPanel()['codigo_vence_en'])->not->toBeNull();

    NodoDePrueba::usarCodigo(strtolower($codigo))->assertCreated()->assertJsonStructure(['nodo_id', 'token']);
    NodoDePrueba::usarCodigo($codigo)->assertStatus(410)->assertJson(['codigo' => 'codigo_vencido']);
    expect(nodoEnElPanel()['nodo'])->toMatchArray(['version' => '0.1.0', 'encendido' => false, 'ultimo_contacto' => null]);
});

it('el código nuevo anula el anterior y no sirve en otra empresa ni para un equipo', function () {
    $anterior = NodoDePrueba::codigo($this->a);
    $vigente = NodoDePrueba::codigo($this->a);
    $deOtra = preg_replace('/^\d+/', (string) $this->b->id, $vigente);
    foreach ([$anterior, $deOtra, 'nada', "{$this->a->id}-AAAA-AAAA"] as $codigo) {
        NodoDePrueba::usarCodigo($codigo)->assertStatus(410);
    }
    EquipoDePrueba::usarCodigo($vigente)->assertStatus(410);
    NodoDePrueba::usarCodigo(EquipoDePrueba::enlace($this->a, 'Ana'))->assertStatus(410);
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('nodo_codigo')->whereNull('anulado_en')->update(['vence_en' => now()->subMinute()]));
    NodoDePrueba::usarCodigo($vigente)->assertStatus(410);
});

it('un local tiene un solo programa y se puede cambiar de computadora retirando el anterior', function () {
    $nodo = NodoDePrueba::registrar($this->a);
    EquipoDePrueba::enElPanel('Ana', 'nodos/enlace', ['local_id' => $this->a->localId])->assertStatus(409)->assertJson(['codigo' => 'local_con_nodo']);
    EquipoDePrueba::enElPanel('Ana', "nodos/$nodo->id/retiro", ['motivo' => 'corto'])->assertUnprocessable();
    EquipoDePrueba::enElPanel('Ana', "nodos/$nodo->id/retiro", ['motivo' => 'Cambiamos la computadora'])->assertNoContent();
    EquipoDePrueba::enElPanel('Ana', "nodos/$nodo->id/retiro", ['motivo' => 'Cambiamos la computadora'])->assertStatus(409);

    $nodo->contactar()->assertForbidden()->assertJson(['codigo' => 'nodo_revocado']);
    NodoDePrueba::registrar($this->a)->contactar()->assertOk();
    expect(Tenancy::ejecutarComo($this->a->id, fn () => DB::table('auditoria')->where('accion', 'like', 'nodo.%')->orderBy('id')->pluck('accion')->all()))
        ->toBe(['nodo.crear_enlace', 'nodo.registrar', 'nodo.retirar', 'nodo.crear_enlace', 'nodo.registrar']);
});

it('nadie toca el programa de otra empresa ni sin permiso', function () {
    $nodo = NodoDePrueba::registrar($this->a);
    $motivo = ['motivo' => 'Cambiamos la computadora'];
    EquipoDePrueba::enElPanel('Beto', "nodos/$nodo->id/retiro", $motivo)->assertNotFound();
    EquipoDePrueba::enElPanel('Beto', 'nodos/enlace', ['local_id' => $this->a->localId])->assertUnprocessable();
    EquipoDePrueba::enElPanel('Memo', "nodos/$nodo->id/retiro", $motivo)->assertForbidden();
    EquipoDePrueba::enElPanel('Memo', 'nodos', metodo: 'GET')->assertForbidden();
    EquipoDePrueba::enElPanel('Beto', 'impresoras/'.impresoraDeA().'/prueba')->assertNotFound();
    expect(EquipoDePrueba::enElPanel('Beto', 'nodos', metodo: 'GET')->json('datos.*.local_id'))->toBe([$this->b->localId]);

    foreach (['', 'nodo_1_x', str_replace("nodo_{$this->a->id}_", "nodo_{$this->b->id}_", $nodo->token), substr($nodo->token, 0, -1).'z', Entrada::token('Ana')] as $token) {
        test()->withToken($token)->postJson('v1/nodo/contacto', [])->assertUnauthorized();
    }
});

it('en el contacto entrega la configuración solo cuando cambia', function () {
    $equipo = EquipoDePrueba::registrar($this->a, 'Ana', $this->ana);
    $impresora = impresoraDeA(['area_preparacion_id' => $this->areaId]);
    impresoraDeA(['nombre' => 'Vieja', 'activa' => false]);
    $nodo = NodoDePrueba::registrar($this->a);
    $contacto = $nodo->contactar()->assertOk()->json();
    $configuracion = $contacto['configuracion'];

    expect($configuracion)->toMatchArray(['local' => ['id' => $this->a->localId, 'nombre' => 'Centro'], 'zona_horaria' => 'America/Lima', 'comprobante_sin_firma' => 'permitido'])
        ->and($configuracion['impresoras'])->toBe([[
            'id' => $impresora, 'nombre' => 'Cocina', 'conexion' => 'red', 'ip' => '192.168.1.50', 'puerto' => 9100, 'nombre_sistema' => null, 'ancho_mm' => 80,
            'area_preparacion_id' => $this->areaId, 'uso' => 'comanda', 'abre_cajon' => false,
        ]])
        ->and($configuracion['areas'])->toBe([['id' => $this->areaId, 'nombre' => 'Parrilla', 'usa_pantalla' => false]])
        ->and($configuracion['mesas'])->toBe([['id' => $this->a->mesaId, 'numero' => 1]])
        ->and($configuracion['dispositivos'])->toBe([['id' => $equipo->id, 'nombre' => 'Caja principal', 'modo' => 'caja', 'clave' => hash('sha256', $equipo->token)]])
        ->and(collect($configuracion['usuarios'])->firstWhere('id', $this->mozo)['capacidades'])->toContain('comanda.enviar')
        ->and(json_encode($contacto))->not->toContain('pin_hash');

    $nodo->contactar(['marca' => $contacto['marca']])->assertOk()->assertJsonMissingPath('configuracion');
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('dispositivo')->where('id', $equipo->id)->update(['revocado_en' => now()]));
    expect($nodo->contactar(['marca' => $contacto['marca']])->json('configuracion.dispositivos'))->toBe([]);
});

it('muestra si está encendido y cómo están sus impresoras', function () {
    $impresora = impresoraDeA();
    $nodo = NodoDePrueba::registrar($this->a);
    $nodo->contactar(['impresoras' => [['id' => $impresora, 'estado' => 'sin_papel']], 'impresoras_del_sistema' => ['EPSON TM-T20']])->assertOk();
    expect(nodoEnElPanel()['nodo'])->toMatchArray([
        'encendido' => true, 'ip_local' => '192.168.1.20', 'impresoras' => [['id' => $impresora, 'nombre' => 'Cocina', 'estado' => 'sin_papel']], 'impresoras_del_sistema' => ['EPSON TM-T20'],
    ]);
    $this->travel(2)->minutes();
    expect(nodoEnElPanel()['nodo']['encendido'])->toBeFalse();
});

it('prueba una impresora y muestra el resultado', function () {
    $impresora = impresoraDeA();
    expect(verPrueba($impresora))->toBeNull();
    EquipoDePrueba::enElPanel('Ana', "impresoras/$impresora/prueba")->assertStatus(409)->assertJson(['codigo' => 'nodo_apagado']);

    $nodo = NodoDePrueba::registrar($this->a);
    $nodo->contactar()->assertJson(['ordenes' => []]);
    $orden = pedirPrueba($impresora);
    expect(verPrueba($impresora))->toMatchArray(['orden_id' => $orden['orden_id'], 'estado' => 'pendiente']);
    $nodo->contactar()->assertJson(['ordenes' => [['orden_id' => $orden['orden_id'], 'tipo' => 'probar_impresora', 'impresora_id' => $impresora]]]);
    $nodo->contactar(['resultados' => [['orden_id' => $orden['orden_id'], 'estado' => 'error', 'detalle' => 'No tiene papel.']]])->assertJson(['ordenes' => []]);
    expect(verPrueba($impresora))->toMatchArray(['estado' => 'error', 'detalle' => 'No tiene papel.']);
});

it('una prueba que nadie recogió no se imprime más tarde', function () {
    $impresora = impresoraDeA();
    $nodo = NodoDePrueba::registrar($this->a);
    $nodo->contactar();
    pedirPrueba($impresora);
    $this->travel(5)->minutes();
    $nodo->contactar()->assertJson(['ordenes' => []]);
    expect(verPrueba($impresora)['estado'])->toBe('sin_respuesta');
});

it('una impresora conectada a la computadora lleva su nombre y no su dirección', function () {
    $datos = ['local_id' => $this->a->localId, 'nombre' => 'Caja', 'puerto' => 9100, 'ancho_mm' => 58, 'uso' => 'comprobante'];
    EquipoDePrueba::enElPanel('Ana', 'impresoras', [...$datos, 'conexion' => 'sistema'])->assertUnprocessable()->assertJsonStructure(['campos' => ['nombre_sistema']]);
    EquipoDePrueba::enElPanel('Ana', 'impresoras', $datos)->assertUnprocessable()->assertJsonStructure(['campos' => ['ip']]);
    $id = EquipoDePrueba::enElPanel('Ana', 'impresoras', [...$datos, 'conexion' => 'sistema', 'nombre_sistema' => 'EPSON TM-T20'])->assertCreated()->json('id');
    EquipoDePrueba::enElPanel('Ana', "impresoras/$id", ['conexion' => 'red'], 'PATCH')->assertUnprocessable()->assertJsonStructure(['campos' => ['ip']]);
    EquipoDePrueba::enElPanel('Ana', "impresoras/$id", ['conexion' => 'red', 'ip' => '192.168.1.9'], 'PATCH')->assertOk()->assertJson(['conexion' => 'red']);
});
