<?php

use Pos\Domain\Permisos\RolDeFabrica;
use Tests\Acceso\Entrada;
use Tests\Costeo\Servidor\Api\CostosPorApi;

conDosEmpresas();

beforeEach(function () {
    $this->surco = CostosPorApi::equipo($this->a);
    Entrada::persona($this->a->id, 'Caja', RolDeFabrica::Cajero, $this->a->localId);
});

function plantilla(string $momento = 'cierre'): array
{
    return CostosPorApi::pedir('POST', 'listas-control', ['nombre' => "Lista de $momento", 'momento' => $momento, 'items' => [
        ['texto' => 'Apagar la parrilla', 'obligatorio' => true, 'exige_foto' => true, 'peso' => 3],
        ['texto' => 'Barrer el salón', 'obligatorio' => false, 'exige_foto' => false, 'peso' => 1],
    ]])->assertCreated()->json();
}

function empezar(int $plantillaId, int $localId, string $quien = 'Caja'): string
{
    return CostosPorApi::pedir('POST', 'listas-llenadas', ['local_id' => $localId, 'plantilla_id' => $plantillaId], $quien)->assertCreated()->json('id');
}

function fotoDePrueba(): string
{
    return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
}

it('no se firma sin los puntos obligatorios y su foto', function () {
    $plantilla = plantilla();
    [$parrilla, $barrer] = array_column($plantilla['items'], 'id');
    $id = empezar($plantilla['id'], $this->a->localId);
    $firmar = fn () => CostosPorApi::pedir('POST', "listas-llenadas/$id/firma", [], 'Caja');

    $firmar()->assertStatus(409)->assertJson(['codigo' => 'faltan_obligatorios', 'items' => [$parrilla]]);
    CostosPorApi::pedir('POST', "listas-llenadas/$id/respuestas", ['item_id' => $parrilla, 'cumple' => true], 'Caja')->assertNoContent();
    $firmar()->assertStatus(409);
    CostosPorApi::pedir('GET', "listas-llenadas/$id/fotos/$parrilla", quien: 'Caja')->assertNotFound();
    CostosPorApi::pedir('POST', "listas-llenadas/$id/respuestas", ['item_id' => $parrilla, 'cumple' => true, 'foto' => 'x'], 'Caja')->assertStatus(422);
    CostosPorApi::pedir('POST', "listas-llenadas/$id/respuestas", ['item_id' => $parrilla, 'cumple' => true, 'foto' => fotoDePrueba(), 'comentario' => 'Listo'], 'Caja')->assertNoContent();
    CostosPorApi::pedir('GET', "listas-llenadas/$id/fotos/$parrilla", quien: 'Caja')->assertExactJson(['foto' => fotoDePrueba()]);
    CostosPorApi::pedir('POST', "listas-llenadas/$id/respuestas", ['item_id' => $barrer, 'cumple' => false], 'Caja')->assertNoContent();
    $firmar()->assertNoContent();

    CostosPorApi::pedir('GET', "listas-llenadas/$id", quien: 'Caja')->assertOk()
        ->assertJson(['estado' => 'firmada', 'puntaje_bp' => 7500, 'firmo' => 'Caja', 'faltan' => [], 'items' => [['respuesta' => ['cumple' => true, 'con_foto' => true, 'comentario' => 'Listo']], []]]);
    $firmar()->assertStatus(409)->assertJsonPath('codigo', 'lista_firmada');
    CostosPorApi::pedir('POST', "listas-llenadas/$id/respuestas", ['item_id' => $barrer, 'cumple' => true], 'Caja')->assertStatus(409);
    expect(CostosPorApi::bitacora('lista.'))->toBe(['lista.crear', 'lista.empezar', 'lista.responder', 'lista.responder', 'lista.responder', 'lista.firmar']);
});

it('cambiar la plantilla no altera la lista ya empezada', function () {
    $plantilla = plantilla();
    $id = empezar($plantilla['id'], $this->a->localId);
    [$parrilla, $barrer] = $plantilla['items'];
    $editada = CostosPorApi::pedir('PATCH', "listas-control/{$plantilla['id']}", ['items' => [[...$parrilla, 'texto' => 'Apagar todo']]])->assertOk()->json('items');

    expect($editada)->toHaveCount(1)->and($editada[0]['id'])->not->toBe($parrilla['id']);
    expect(array_column(CostosPorApi::pedir('GET', "listas-llenadas/$id", quien: 'Caja')->json('items'), 'texto'))->toBe(['Apagar la parrilla', 'Barrer el salón']);
    CostosPorApi::pedir('POST', "listas-llenadas/$id/respuestas", ['item_id' => $editada[0]['id'], 'cumple' => true], 'Caja')->assertStatus(422);
});

it('guardar la plantilla sin cambios conserva sus puntos', function () {
    $plantilla = plantilla();

    expect(CostosPorApi::pedir('PATCH', "listas-control/{$plantilla['id']}", ['items' => $plantilla['items']])->assertOk()->json('items'))->toBe($plantilla['items']);
    expect(CostosPorApi::bitacora('lista.editar'))->toBe([]);
});

it('no abre dos veces la misma lista ni una archivada', function () {
    $plantilla = plantilla();
    $id = empezar($plantilla['id'], $this->a->localId);
    $otra = ['local_id' => $this->a->localId, 'plantilla_id' => $plantilla['id']];

    CostosPorApi::pedir('POST', 'listas-llenadas', $otra, 'Caja')->assertStatus(409)->assertJson(['codigo' => 'lista_en_curso', 'ejecucion_id' => $id]);
    CostosPorApi::pedir('POST', "listas-llenadas/$id/anulacion", ['motivo' => 'Me equivoqué'], 'Caja')->assertNoContent();
    CostosPorApi::pedir('POST', "listas-control/{$plantilla['id']}/baja", ['motivo' => 'Ya no se usa'])->assertNoContent();
    CostosPorApi::pedir('POST', 'listas-llenadas', $otra, 'Caja')->assertStatus(409)->assertJsonPath('codigo', 'lista_archivada');
    CostosPorApi::pedir('POST', "listas-control/{$plantilla['id']}/alta")->assertNoContent();
    empezar($plantilla['id'], $this->a->localId);
});

it('la auditoría la hace quien configura y puede firmarse con faltas', function () {
    $plantilla = plantilla('auditoria');
    [$parrilla] = array_column($plantilla['items'], 'id');
    CostosPorApi::pedir('POST', 'listas-llenadas', ['local_id' => $this->a->localId, 'plantilla_id' => $plantilla['id']], 'Caja')->assertForbidden();
    $id = empezar($plantilla['id'], $this->a->localId, 'Ana');
    CostosPorApi::pedir('POST', "listas-llenadas/$id/respuestas", ['item_id' => $parrilla, 'cumple' => false])->assertNoContent();
    CostosPorApi::pedir('POST', "listas-llenadas/$id/firma")->assertNoContent();
    CostosPorApi::pedir('GET', "listas-llenadas/$id")->assertJson(['estado' => 'firmada', 'puntaje_bp' => 0]);
    CostosPorApi::pedir('GET', 'reportes/auditorias')->assertOk()->assertJson(['datos' => [['local' => 'Centro', 'auditorias' => 1, 'puntaje_bp' => 0], ['local' => 'Surco', 'auditorias' => 0, 'puntaje_bp' => null]]]);
});

it('cada quien ve las listas y las incidencias de sus locales', function () {
    $plantilla = plantilla();
    $id = empezar($plantilla['id'], $this->a->localId);
    empezar($plantilla['id'], $this->surco, 'Nora');

    CostosPorApi::pedir('GET', 'listas-llenadas', quien: 'Caja')->assertJsonCount(1, 'datos');
    CostosPorApi::pedir('GET', 'listas-llenadas')->assertJsonCount(2, 'datos');
    CostosPorApi::pedir('GET', 'listas-llenadas', ['local_id' => $this->a->localId], 'Nora')->assertForbidden();
    CostosPorApi::pedir('GET', "listas-llenadas/$id", quien: 'Nora')->assertForbidden();
    CostosPorApi::pedir('GET', 'listas-llenadas', quien: 'Memo')->assertForbidden();
    CostosPorApi::pedir('POST', 'listas-control', [], 'Caja')->assertForbidden();
});

it('la incidencia llega al gerente y se resuelve con su solución', function () {
    $plantilla = plantilla();
    $lista = empezar($plantilla['id'], $this->a->localId);
    $parrilla = $plantilla['items'][0]['id'];
    $id = CostosPorApi::pedir('POST', 'incidencias', ['local_id' => $this->a->localId, 'descripcion' => 'Fuga de gas', 'ejecucion_id' => $lista, 'item_id' => $parrilla], 'Caja')->assertCreated()->json('id');
    CostosPorApi::pedir('POST', 'incidencias', ['local_id' => $this->surco, 'descripcion' => 'x', 'ejecucion_id' => $lista], 'Nora')->assertStatus(422);

    $avisos = fn (string $quien) => array_column(CostosPorApi::pedir('GET', 'avisos', quien: $quien)->assertOk()->json('datos'), 'tipo');
    expect($avisos('Sara'))->toContain('incidencia_abierta')->and($avisos('Caja'))->not->toContain('incidencia_abierta');

    CostosPorApi::pedir('POST', "incidencias/$id/atencion", [], 'Caja')->assertForbidden();
    CostosPorApi::pedir('POST', "incidencias/$id/atencion", [], 'Sara')->assertNoContent();
    CostosPorApi::pedir('POST', "incidencias/$id/solucion", [], 'Sara')->assertStatus(422);
    CostosPorApi::pedir('POST', "incidencias/$id/solucion", ['solucion' => 'Se cambió la válvula'], 'Sara')->assertNoContent();
    CostosPorApi::pedir('GET', "incidencias/$id", quien: 'Caja')->assertJson(['estado' => 'resuelta', 'punto' => 'Apagar la parrilla', 'atendio' => 'Sara', 'solucion' => 'Se cambió la válvula']);
    CostosPorApi::pedir('POST', "incidencias/$id/solucion", ['solucion' => 'x'], 'Sara')->assertStatus(409)->assertJsonPath('codigo', 'incidencia_resuelta');
    expect($avisos('Sara'))->not->toContain('incidencia_abierta');
});
