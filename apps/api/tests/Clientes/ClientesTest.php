<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Domain\Permisos\RolDeFabrica;
use Tests\Acceso\Entrada;
use Tests\Clientes\ClientesDePrueba as Clientes;

conDosEmpresas();

beforeEach(function () {
    $this->dueno = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    Entrada::persona($this->a->id, 'Abel', RolDeFabrica::Administrador);
    Entrada::persona($this->a->id, 'Luz', RolDeFabrica::Administrador, $this->a->localId);
    $this->ajeno = Clientes::crear($this->b, Entrada::persona($this->b->id, 'Beto', RolDeFabrica::Dueno));
});

it('guarda la ficha, sus direcciones y sus permisos sin dejar datos personales en la bitácora', function () {
    $id = Clientes::pedir('POST', 'clientes', ['nombre' => 'Rosa Quispe', 'tipo_doc' => '1', 'num_doc' => '45678912', 'telefono' => '987654321', 'correo' => 'rosa@ejemplo.com'])->assertCreated()->json('id');
    Clientes::pedir('PATCH', "clientes/$id", ['nombre' => 'Rosa Quispe Rojas'])->assertOk()->assertJsonPath('nombre', 'Rosa Quispe Rojas');
    $direccion = Clientes::pedir('POST', "clientes/$id/direcciones", ['direccion' => 'Jr. Puno 210', 'referencia' => 'Puerta azul'])->assertCreated()->json('direcciones.0.id');
    Clientes::pedir('POST', "clientes/$id/direcciones/$direccion/retiro")->assertOk()->assertJsonPath('direcciones', []);

    Clientes::pedir('POST', "clientes/$id/consentimientos", ['finalidad' => 'marketing', 'otorgado' => false, 'canal' => 'telefono'])->assertConflict();
    Clientes::pedir('POST', "clientes/$id/consentimientos", ['finalidad' => 'marketing', 'otorgado' => true, 'canal' => 'presencial'])->assertUnprocessable()->assertJsonStructure(['campos' => ['texto_aceptado']]);
    Clientes::pedir('POST', "clientes/$id/consentimientos", ['finalidad' => 'marketing', 'otorgado' => true, 'canal' => 'presencial', 'texto_aceptado' => 'Acepto recibir ofertas'])->assertCreated();
    Clientes::pedir('POST', "clientes/$id/consentimientos", ['finalidad' => 'marketing', 'otorgado' => false, 'canal' => 'telefono'])->assertCreated()
        ->assertJsonCount(1, 'consentimientos')->assertJsonPath('consentimientos.0.otorgado', false)->assertJsonPath('consentimientos.0.texto_aceptado', 'Acepto recibir ofertas');

    $bitacora = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('auditoria')->where('objeto_tipo', 'cliente')->get()->toJson());
    foreach (['Rosa', '45678912', '987654321', 'rosa@', 'Puno', 'Acepto'] as $dato) {
        expect($bitacora)->not->toContain($dato);
    }
});

it('revisa el documento', function (array $datos, string $campo) {
    Clientes::pedir('POST', 'clientes', ['nombre' => 'Rosa', ...$datos])->assertUnprocessable()->assertJsonStructure(['campos' => [$campo]]);
})->with([
    'DNI corto' => [['tipo_doc' => '1', 'num_doc' => '123'], 'num_doc'],
    'RUC incorrecto' => [['tipo_doc' => '6', 'num_doc' => '99999999999'], 'num_doc'],
    'número sin tipo' => [['num_doc' => '45678912'], 'tipo_doc'],
    'tipo sin número' => [['tipo_doc' => '1'], 'num_doc'],
]);

it('no repite un documento', function () {
    $datos = ['nombre' => 'Rosa', 'tipo_doc' => '1', 'num_doc' => '45678912'];
    Clientes::pedir('POST', 'clientes', $datos)->assertCreated();
    Clientes::pedir('POST', 'clientes', $datos)->assertConflict()->assertJsonPath('codigo', 'ya_existe');
});

it('exporta y elimina los datos de una persona, también los que guardó el servidor', function () {
    $id = Clientes::pedir('POST', 'clientes', ['nombre' => 'Rosa Quispe', 'tipo_doc' => '1', 'num_doc' => '45678912', 'telefono' => '987654321'])->json('id');
    $otro = Clientes::pedir('POST', 'clientes', ['nombre' => 'Mario Díaz'])->json('id');
    Clientes::pedir('POST', "clientes/$id/direcciones", ['direccion' => 'Jr. Puno 210']);
    Clientes::pedir('POST', "clientes/$id/consentimientos", ['finalidad' => 'servicio', 'otorgado' => true, 'canal' => 'web', 'texto_aceptado' => 'Acepto']);
    $evento = ['local_id' => $this->a->localId, 'cliente_nombre' => 'Rosa Quispe', 'tipo_evento' => 'Boda', 'personas' => 50, 'fecha_evento' => now()->addDays(60)->format('Y-m-d\TH:i:sP'), 'vigente_hasta' => now()->addDays(20)->toDateString()];
    $cotizacion = Clientes::pedir('POST', 'cotizaciones', $evento)->assertCreated()->json('id');
    Clientes::pedir('PATCH', "cotizaciones/$cotizacion", ['cliente_id' => $id])->assertOk();
    Clientes::pedir('POST', 'tarjetas-regalo', ['monto_cent' => 5000, 'cliente_id' => $id])->assertCreated();
    Tenancy::ejecutarComo($this->a->id, function () use ($id): void {
        DB::table('venta')->where('id', $this->a->ventaId)->update(['cliente_id' => $id, 'estado' => 'cobrada', 'total_cent' => 4500]);
        DB::table('pedido_delivery')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $this->a->id, 'venta_id' => $this->a->ventaId, 'dia_operativo' => '2026-12-15', 'direccion' => 'Jr. Puno 210', 'telefono' => '987654321']);
    });

    Clientes::pedir('GET', "clientes/$id")->assertJsonPath('consumo', ['visitas' => 1, 'total_cent' => 4500, 'ultima_visita' => '2026-12-15']);
    Clientes::pedir('GET', "clientes/$id/exportacion")->assertOk()
        ->assertJsonPath('ficha.nombre', 'Rosa Quispe')->assertJsonPath('ficha.direcciones.0.direccion', 'Jr. Puno 210')->assertJsonCount(1, 'consentimientos')
        ->assertJsonCount(1, 'historial.ventas')->assertJsonCount(1, 'historial.cotizaciones')->assertJsonCount(1, 'historial.tarjetas_de_regalo')->assertJsonPath('historial.entregas.0.telefono', '987654321');

    Clientes::pedir('POST', "clientes/$id/anonimizacion")->assertNoContent();
    Clientes::pedir('POST', "clientes/$id/anonimizacion")->assertNoContent();

    $todo = Tenancy::ejecutarComo($this->a->id, fn () => collect(['cliente', 'cliente_direccion', 'cliente_consentimiento', 'cotizacion', 'pedido_delivery', 'operacion_en_linea', 'auditoria'])
        ->map(fn (string $tabla) => DB::table($tabla)->get()->toJson(JSON_UNESCAPED_UNICODE))->implode(''));
    foreach (['Rosa', '45678912', '987654321', 'Puno', 'Acepto'] as $dato) {
        expect($todo)->not->toContain($dato);
    }
    expect($todo)->toContain('Mario Díaz');
    Tenancy::ejecutarComo($this->a->id, fn () => expect(DB::table('venta')->where('id', $this->a->ventaId)->first())->cliente_id->toBeNull()->total_cent->toBe(4500));
    Clientes::pedir('GET', "clientes/$id")->assertOk()->assertJsonPath('nombre', null);
    Clientes::pedir('PATCH', "clientes/$id", ['nombre' => 'X'])->assertConflict()->assertJsonPath('codigo', 'cliente_anonimizado');
    Clientes::pedir('GET', 'clientes')->assertJsonPath('datos.*.id', [$otro]);
});

it('solo los atiende quien administra toda la empresa, y solo el dueño exporta o elimina', function () {
    $id = Clientes::crear($this->a, $this->dueno)['clienteId'];
    Clientes::pedir('GET', 'clientes', [], 'Abel')->assertOk();
    foreach (['clientes', "clientes/$id", 'tarjetas-regalo', 'reportes/pasivo-tarjetas-regalo'] as $ruta) {
        Clientes::pedir('GET', $ruta, [], 'Luz')->assertForbidden();
    }
    Clientes::pedir('GET', "clientes/$id/exportacion", [], 'Abel')->assertForbidden();
    Clientes::pedir('POST', "clientes/$id/anonimizacion", [], 'Abel')->assertForbidden();
});

it('no alcanza a los clientes ni a las tarjetas de otra empresa', function () {
    ['clienteId' => $cliente, 'tarjetaId' => $tarjeta] = $this->ajeno;
    Clientes::pedir('PATCH', "clientes/$cliente", ['nombre' => 'X'])->assertNotFound();
    Clientes::pedir('POST', "clientes/$cliente/direcciones", ['direccion' => 'X'])->assertNotFound();
    Clientes::pedir('POST', "clientes/$cliente/anonimizacion")->assertNotFound();
    Clientes::pedir('POST', "tarjetas-regalo/$tarjeta/anulacion", ['motivo' => 'X'])->assertNotFound();
    Clientes::pedir('POST', 'tarjetas-regalo', ['monto_cent' => 5000, 'cliente_id' => $cliente])->assertUnprocessable()->assertJsonPath('codigo', 'relacion_invalida');
});
