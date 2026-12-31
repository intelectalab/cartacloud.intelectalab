<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Canales\EnlacePublico;
use Pos\Infrastructure\Permisos\Local;
use Tests\Acceso\Entrada;
use Tests\Canales\Servidor\CanalesDePrueba;

conDosEmpresas();
beforeEach(function () {
    $this->ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $this->a = CanalesDePrueba::abrir($this->a);
    $this->b = CanalesDePrueba::abrir($this->b);
    $this->codigo = CanalesDePrueba::codigo($this->a, 'local');
});

function conEmpresaDe(string $codigo, int $empresaId): string
{
    return $empresaId.'-'.Str::after($codigo, '-');
}

it('cada código abre solo su empresa y no muestra datos internos', function () {
    $contenido = CanalesDePrueba::leer("enlaces/$this->codigo")->assertOk()->assertJson(['tipo' => 'local', 'empresa' => 'Pollería', 'mesa' => null])->getContent();

    expect($contenido)->not->toContain('20111111111')->not->toContain('tenant');
    CanalesDePrueba::leer('enlaces/'.conEmpresaDe($this->codigo, $this->b->id))->assertNotFound();
    CanalesDePrueba::leer('enlaces/'.conEmpresaDe($this->codigo, $this->b->id).'/carta')->assertNotFound();
});

it('el seguimiento de una empresa no sirve en otra', function () {
    $seguimiento = CanalesDePrueba::enviar("enlaces/$this->codigo/fila", ['nombre' => 'Rosa', 'personas' => 2])->assertCreated()->json('seguimiento');

    CanalesDePrueba::leer("fila/$seguimiento")->assertOk();
    CanalesDePrueba::leer('fila/'.conEmpresaDe($seguimiento, $this->b->id))->assertNotFound();
    CanalesDePrueba::leer("pedidos/$seguimiento")->assertNotFound();
    CanalesDePrueba::leer("reservas/$seguimiento")->assertNotFound();
});

it('un código inexistente, retirado, apagado o de una empresa suspendida responde lo mismo', function () {
    $noEsta = CanalesDePrueba::leer('enlaces/'.$this->a->id.'-aaaaaaaaaaaaaaaa')->assertNotFound()->json();
    $igual = fn () => expect(CanalesDePrueba::leer("enlaces/$this->codigo")->assertNotFound()->json())->toBe($noEsta);
    foreach (['999999999-aaaaaaaaaaaaaaaa', 'cualquiera', '1 or 1=1', '0-aaaaaaaaaaaaaaaa'] as $codigo) {
        expect(CanalesDePrueba::leer('enlaces/'.rawurlencode($codigo))->assertNotFound()->json())->toBe($noEsta);
    }

    Tenancy::ejecutarComo($this->a->id, fn () => Local::query()->update(['carta_publica' => false]));
    $igual();
    Tenancy::ejecutarComo($this->a->id, fn () => Local::query()->update(['carta_publica' => true]));
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('empresa')->update(['estado_suscripcion' => 'suspendida']));
    $igual();
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('empresa')->update(['estado_suscripcion' => 'activa']));

    $id = Tenancy::ejecutarComo($this->a->id, fn () => EnlacePublico::query()->where('codigo', $this->codigo)->value('id'));
    $nuevo = $this->withToken(Entrada::token('Ana'))->postJson("v1/enlaces-publicos/$id/renovacion", ['motivo' => 'Se copió'], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('direccion');
    $igual();
    CanalesDePrueba::leer('enlaces/'.Str::afterLast($nuevo, '/'))->assertOk();
});

it('limita los códigos errados, las lecturas y los envíos', function () {
    config(['canales.enlaces_errados_por_minuto' => 2, 'canales.lecturas_por_minuto' => 5, 'canales.envios_por_minuto' => 1]);
    $entrar = fn () => CanalesDePrueba::enviar("enlaces/$this->codigo/fila", ['nombre' => 'Rosa', 'personas' => 2]);
    $entrar()->assertCreated();
    $entrar()->assertTooManyRequests()->assertHeader('Retry-After');
    CanalesDePrueba::leer("enlaces/$this->codigo")->assertOk();
    CanalesDePrueba::leer('enlaces/'.$this->a->id.'-aaaaaaaaaaaaaaaa')->assertNotFound();
    CanalesDePrueba::leer('fila/'.$this->a->id.'-aaaaaaaaaaaaaaaa')->assertNotFound();
    CanalesDePrueba::leer("enlaces/$this->codigo")->assertTooManyRequests();
});

it('crea un código por local y por mesa una sola vez', function () {
    $pedir = fn (string $metodo) => $this->withToken(Entrada::token('Ana'))->json($metodo, 'v1/enlaces-publicos', ['local_id' => $this->a->localId], ['Idempotency-Key' => (string) Str::uuid()]);
    $antes = $pedir('GET')->assertOk()->assertJsonCount(4, 'enlaces')->assertJson(['mesas_sin_codigo' => 0, 'carta_publica' => true])->assertJsonStructure(['empresa'])->json('enlaces');

    expect($pedir('POST')->assertCreated()->json('enlaces'))->toBe($antes);
});
