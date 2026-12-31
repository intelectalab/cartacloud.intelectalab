<?php

use Core\Auth\Acceso\Accesos;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\RolDeFabrica;
use PragmaRX\Google2FA\Google2FA;
use Tests\Acceso\Entrada;

conDosEmpresas();

beforeEach(function () {
    $this->ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $this->beto = Entrada::persona($this->b->id, 'Beto', RolDeFabrica::Dueno);
});

function acciones(int $empresaId): array
{
    return Tenancy::ejecutarComo($empresaId, fn () => DB::table('auditoria')->where('accion', 'like', 'acceso.%')->orderBy('id')->pluck('accion')->all());
}

it('entra y la empresa sale de la sesión', function () {
    $this->withToken(Entrada::token('Ana'))->getJson("v1/sesion?tenant_id={$this->b->id}")->assertOk()
        ->assertJson(['id' => $this->ana, 'nombre' => 'Ana', 'rol' => 'Dueño', 'segundo_factor' => false])
        ->assertJsonCount(41, 'capacidades')->assertJsonPath('locales.*.id', [$this->a->localId]);
    $this->withToken(Entrada::token('Beto'))->getJson('v1/sesion')->assertJsonPath('id', $this->beto);
});

it('guarda solo el resumen del token y de la contraseña', function () {
    $token = Entrada::token('Ana');

    expect(DB::table('nucleo.sesion')->where('token_hash', $token)->exists())->toBeFalse()
        ->and(DB::table('nucleo.sesion')->where('token_hash', hash('sha256', $token))->exists())->toBeTrue()
        ->and(DB::table('nucleo.cuenta')->where('contrasena_hash', Entrada::CONTRASENA)->exists())->toBeFalse();
});

it('responde lo mismo si falla el correo o la contraseña', function () {
    $sinCuenta = Entrada::entrar('Nadie')->assertUnauthorized();
    $sinClave = Entrada::entrar('Ana', ['contrasena' => 'otra'])->assertUnauthorized();

    expect($sinCuenta->json())->toBe($sinClave->json())->and($sinClave->json('codigo'))->toBe('credenciales_invalidas')
        ->and(acciones($this->a->id))->toContain('acceso.fallar');
});

it('acepta el correo con mayúsculas y espacios', function () {
    Entrada::entrar('Ana', ['correo' => ' ANA@Ejemplo.com '])->assertCreated();
});

it('bloquea después de cinco fallos y luego vuelve a permitir', function () {
    foreach (range(1, 5) as $intento) {
        Entrada::entrar('Ana', ['contrasena' => 'otra'])->assertUnauthorized();
    }
    Entrada::entrar('Ana')->assertTooManyRequests()->assertHeader('Retry-After');
    Entrada::entrar('Beto')->assertCreated();
    $this->travel(6)->minutes();
    Entrada::entrar('Ana')->assertCreated();
});

it('no deja pasar sin sesión, con una vencida, cerrada o inventada', function () {
    $this->getJson('v1/sesion')->assertUnauthorized();
    $this->withToken('inventado')->getJson('v1/sesion')->assertUnauthorized();

    $token = Entrada::token('Ana');
    $otro = Entrada::token('Ana');
    $this->withToken($token)->postJson('v1/sesion/cierre')->assertNoContent();
    $this->withToken($token)->getJson('v1/sesion')->assertUnauthorized();
    $this->withToken($otro)->getJson('v1/sesion')->assertOk();

    DB::table('nucleo.sesion')->update(['vence_en' => DB::raw("now() - interval '1 second'")]);
    $this->withToken($otro)->getJson('v1/sesion')->assertUnauthorized();
});

it('un enlace sirve una vez, vence y se anula con el siguiente', function () {
    $crear = fn () => Tenancy::ejecutarComo($this->a->id, fn () => Accesos::crearEnlace($this->ana, 'ignorado@ejemplo.com'));
    $usar = fn (string $enlace) => $this->postJson('v1/acceso/contrasena', ['enlace' => $enlace, 'contrasena' => 'una-clave-nueva']);
    $sesion = Entrada::token('Ana');

    $viejo = $crear();
    $nuevo = $crear();
    $usar($viejo)->assertUnprocessable()->assertJsonPath('codigo', 'enlace_vencido');
    $usar($nuevo)->assertNoContent();
    $usar($nuevo)->assertUnprocessable();
    $this->withToken($sesion)->getJson('v1/sesion')->assertUnauthorized();
    Entrada::entrar('Ana')->assertUnauthorized();
    Entrada::entrar('Ana', ['contrasena' => 'una-clave-nueva'])->assertCreated();

    $vencido = $crear();
    DB::table('nucleo.enlace_de_acceso')->update(['vence_en' => DB::raw("now() - interval '1 second'")]);
    $usar($vencido)->assertUnprocessable();
});

it('exige una contraseña de diez caracteres', function () {
    $this->postJson('v1/acceso/contrasena', ['enlace' => 'x', 'contrasena' => 'corta'])->assertUnprocessable()->assertJsonStructure(['campos' => ['contrasena']]);
});

it('pide el segundo factor, no repite un código y se puede quitar', function () {
    $codigos = new Google2FA;
    $token = Entrada::token('Ana');
    $secreto = $this->withToken($token)->postJson('v1/sesion/segundo-factor')->assertOk()->json('secreto');
    expect(DB::table('nucleo.cuenta')->where('segundo_factor_secreto', $secreto)->exists())->toBeFalse();
    Entrada::entrar('Ana')->assertCreated();

    $this->postJson('v1/sesion/segundo-factor/confirmacion', ['codigo' => '000000'])->assertUnprocessable();
    $codigo = $codigos->getCurrentOtp($secreto);
    $this->postJson('v1/sesion/segundo-factor/confirmacion', ['codigo' => $codigo])->assertNoContent();
    $this->postJson('v1/sesion/segundo-factor')->assertConflict();

    Entrada::entrar('Ana')->assertUnauthorized()->assertJsonPath('codigo', 'falta_segundo_factor');
    Entrada::entrar('Ana', ['contrasena' => 'otra'])->assertJsonPath('codigo', 'credenciales_invalidas');
    Entrada::entrar('Ana', ['codigo' => $codigo])->assertJsonPath('codigo', 'credenciales_invalidas');
    $siguiente = $codigos->oathTotp($secreto, $codigos->getTimestamp() + 1);
    Entrada::entrar('Ana', ['codigo' => $siguiente])->assertCreated();

    $this->withToken($token)->postJson('v1/sesion/segundo-factor/baja', ['contrasena' => 'otra'])->assertUnprocessable();
    $this->postJson('v1/sesion/segundo-factor/baja', ['contrasena' => Entrada::CONTRASENA])->assertNoContent();
    Entrada::entrar('Ana')->assertCreated();
});

it('anota las entradas sin guardar claves', function () {
    Entrada::token('Ana');
    $registros = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('auditoria')->where('accion', 'like', 'acceso.%')->get());

    expect($registros->pluck('accion')->all())->toBe(['acceso.crear_enlace', 'acceso.crear_contrasena', 'acceso.entrar'])
        ->and($registros->toJson())->not->toContain(Entrada::CONTRASENA);
});
