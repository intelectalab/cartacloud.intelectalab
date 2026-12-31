<?php

use Core\Auth\Tenancy\Tenancy;
use Core\Sunat\Envio\MotivoDeFallo;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\RolDeFabrica;
use Tests\Acceso\Entrada;
use Tests\Comprobantes\SunatFalsa;
use Tests\Dispositivos\EquipoDePrueba;
use Tests\Sunat\Papeles;

conDosEmpresas();

const RUTA = 'configuracion/sunat/credencial';

beforeEach(function () {
    Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $this->datos = ['certificado' => base64_encode(Papeles::pfx('20111111111')), 'contrasena' => Papeles::CONTRASENA, 'usuario_sol' => 'prueba01', 'clave_sol' => 'no-es-real'];
});

function guardada(): ?stdClass
{
    return Tenancy::ejecutarComo(test()->a->id, fn () => DB::table('credencial_sunat')->whereNull('retirada_en')->first());
}

it('se guarda cifrada y nunca se vuelve a mostrar', function () {
    $respuesta = EquipoDePrueba::enElPanel('Ana', RUTA, $this->datos)->assertOk()->assertJson(['situacion' => 'apagado', 'ambiente' => null, 'credencial' => ['usuario_sol' => 'PRUEBA01', 'clave_comprobada_en' => null]]);
    $visto = $respuesta->getContent().EquipoDePrueba::enElPanel('Ana', 'configuracion/sunat', metodo: 'GET')->assertOk()->getContent();
    $bitacora = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('auditoria')->get()->toJson());

    foreach (['certificado', 'contrasena', 'clave_sol'] as $campo) {
        expect($visto)->not->toContain($this->datos[$campo])
            ->and($bitacora)->not->toContain($this->datos[$campo])
            ->and(guardada()->$campo)->not->toContain($this->datos[$campo])
            ->and($respuesta->json("credencial.$campo"))->toBeNull();
    }
});

it('no guarda un certificado que no sirve', function (Closure $cambiar) {
    EquipoDePrueba::enElPanel('Ana', RUTA, [...$this->datos, ...$cambiar()])->assertUnprocessable()->assertJsonStructure(['campos' => ['certificado']]);

    expect(guardada())->toBeNull();
})->with([
    'otra contraseña' => [fn () => ['contrasena' => 'otra']],
    'no es un certificado' => [fn () => ['certificado' => base64_encode('hola')]],
    'no es base64' => [fn () => ['certificado' => '***']],
    'de otra empresa' => [fn () => ['certificado' => base64_encode(Papeles::pfx('20131312955'))]],
]);

it('con el envío encendido prueba la clave antes de guardar', function () {
    $sunat = SunatFalsa::encender();
    $sunat->respuestas = [SunatFalsa::fallo(MotivoDeFallo::Credenciales, '0102'), SunatFalsa::fallo(MotivoDeFallo::Tiempo)];
    EquipoDePrueba::enElPanel('Ana', RUTA, $this->datos)->assertUnprocessable()->assertJsonStructure(['campos' => ['clave_sol']]);
    EquipoDePrueba::enElPanel('Ana', RUTA, $this->datos)->assertStatus(503);
    expect(guardada())->toBeNull();

    EquipoDePrueba::enElPanel('Ana', RUTA, $this->datos)->assertOk()->assertJson(['ambiente' => 'pruebas'])->assertJsonPath('credencial.clave_comprobada_en', fn ($fecha) => $fecha !== null);
});

it('reemplazar o retirar vacía los secretos anteriores', function () {
    EquipoDePrueba::enElPanel('Ana', RUTA, $this->datos)->assertOk();
    EquipoDePrueba::enElPanel('Ana', RUTA, $this->datos)->assertOk();
    EquipoDePrueba::enElPanel('Ana', RUTA.'/retiro', ['motivo' => 'Cambio de contador'])->assertOk()->assertJson(['situacion' => 'sin_datos', 'credencial' => null]);
    EquipoDePrueba::enElPanel('Ana', RUTA.'/retiro', ['motivo' => 'Cambio de contador'])->assertNotFound();

    $filas = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('credencial_sunat')->get());
    expect($filas)->toHaveCount(2)->and($filas->pluck('certificado')->merge($filas->pluck('contrasena'))->merge($filas->pluck('clave_sol'))->filter())->toBeEmpty();
});

it('es solo de quien configura y de su empresa', function () {
    Entrada::persona($this->a->id, 'Memo', RolDeFabrica::Mozo, $this->a->localId);
    Entrada::persona($this->b->id, 'Beto', RolDeFabrica::Dueno);
    EquipoDePrueba::enElPanel('Ana', RUTA, $this->datos)->assertOk();

    EquipoDePrueba::enElPanel('Memo', RUTA, $this->datos)->assertForbidden();
    EquipoDePrueba::enElPanel('Memo', 'configuracion/sunat', metodo: 'GET')->assertForbidden();
    EquipoDePrueba::enElPanel('Beto', 'configuracion/sunat', metodo: 'GET')->assertOk()->assertJson(['credencial' => null]);
});
