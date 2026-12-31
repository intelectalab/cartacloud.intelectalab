<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Domain\Permisos\RolDeFabrica;
use Tests\Acceso\Entrada;
use Tests\Dispositivos\EquipoDePrueba;

conDosEmpresas();

beforeEach(function () {
    $this->ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $this->memo = Entrada::persona($this->a->id, 'Memo', RolDeFabrica::Mozo, $this->a->localId);
    $this->beto = Entrada::persona($this->b->id, 'Beto', RolDeFabrica::Dueno);
});

function enlaceDelSalon(string $modo, string $quien = 'Ana', ?int $localId = null)
{
    return EquipoDePrueba::enElPanel($quien, 'equipos-salon/enlace', ['local_id' => $localId ?? test()->a->localId, 'modo' => $modo]);
}

it('activa varios equipos de mozo y de cocina en el mismo local, sin caja ni series', function () {
    $codigos = array_map(fn (string $modo) => enlaceDelSalon($modo)->assertCreated()->json('codigo_enlace'), ['mozo', 'mozo', 'cocina']);
    foreach ($codigos as $orden => $codigo) {
        EquipoDePrueba::usarCodigo($codigo, "Equipo $orden")->assertCreated()
            ->assertJson(['modo' => $orden < 2 ? 'mozo' : 'cocina', 'caja_id' => null, 'local_id' => $this->a->localId]);
    }
    EquipoDePrueba::usarCodigo($codigos[0])->assertStatus(410);

    $lista = EquipoDePrueba::enElPanel('Ana', 'equipos-salon', metodo: 'GET')->assertOk()->json('datos');
    expect(array_column($lista, 'modo'))->toBe(['mozo', 'mozo', 'cocina'])->and($lista[0])->toHaveKeys(['id', 'nombre', 'local', 'ultimo_contacto'])
        ->and(json_encode($lista))->not->toContain('token')
        ->and(Tenancy::ejecutarComo($this->a->id, fn () => DB::table('serie_comprobante')->where('estado', 'activa')->where('caja_id', $this->a->cajaId)->count()))->toBe(0);
});

it('un equipo de mozo descarga la carta y no recibe series ni puede vender', function () {
    $registro = EquipoDePrueba::usarCodigo(enlaceDelSalon('mozo')->json('codigo_enlace'))->json();
    $datos = test()->withToken($registro['token'])->getJson('v1/sync/descarga')->assertOk()->json('entidades');
    expect($datos['serie_comprobante'])->toBe([])->and($datos['turno_caja'])->toBe([])->and($datos['mesa'])->not->toBe([])
        ->and($datos['pedido_del_dia'])->toBe([]);
    $abrir = ['operacion_uuid' => (string) Str::uuid(), 'tipo' => 'turno.abrir', 'secuencia_local' => 1, 'hora_dispositivo' => now('UTC')->toIso8601ZuluString(), 'usuario_id' => $this->ana,
        'datos' => ['turno_id' => (string) Str::uuid(), 'dia_operativo' => now('America/Lima')->toDateString(), 'abierto_en' => now('UTC')->toIso8601ZuluString(), 'fondo_cent' => 0]];
    $subida = test()->withToken($registro['token'])->postJson('v1/sync/carga', ['hora_dispositivo' => now('UTC')->toIso8601ZuluString(), 'operaciones' => [$abrir]])->assertOk();
    expect($subida->json('resultados.0.resultado'))->toBe('rechazada');
    test()->withToken($registro['token'])->postJson("v1/cajas/{$this->a->cajaId}/liberar", [], ['X-Usuario-Id' => (string) $this->ana])->assertNotFound();
});

it('se retira con motivo y deja de funcionar', function () {
    $registro = EquipoDePrueba::usarCodigo(enlaceDelSalon('cocina')->json('codigo_enlace'))->json();
    $ruta = "equipos-salon/{$registro['dispositivo_id']}/retiro";
    EquipoDePrueba::enElPanel('Ana', $ruta, ['motivo' => 'corto'])->assertUnprocessable();
    EquipoDePrueba::enElPanel('Beto', $ruta, ['motivo' => 'Se dañó la pantalla'])->assertNotFound();
    EquipoDePrueba::enElPanel('Ana', $ruta, ['motivo' => 'Se dañó la pantalla'])->assertNoContent();
    EquipoDePrueba::enElPanel('Ana', $ruta, ['motivo' => 'Se dañó la pantalla'])->assertConflict()->assertJson(['codigo' => 'equipo_ya_revocado']);
    test()->withToken($registro['token'])->getJson('v1/sync/descarga')->assertForbidden();
    expect(EquipoDePrueba::enElPanel('Ana', 'equipos-salon', metodo: 'GET')->json('datos'))->toBe([]);
});

it('no se retira por aquí el equipo de una caja', function () {
    $caja = EquipoDePrueba::registrar($this->a, 'Ana', $this->ana);
    EquipoDePrueba::enElPanel('Ana', "equipos-salon/$caja->id/retiro", ['motivo' => 'Se dañó la pantalla'])->assertNotFound();
});

it('solo quien registra equipos crea códigos, y solo en su local', function () {
    enlaceDelSalon('mozo', 'Memo')->assertForbidden();
    enlaceDelSalon('caja')->assertUnprocessable();
    expect(enlaceDelSalon('mozo', 'Ana', $this->b->localId)->status())->toBeIn([403, 404, 422]);
    expect(EquipoDePrueba::enElPanel('Beto', 'equipos-salon', metodo: 'GET')->json('datos'))->toBe([]);
});
