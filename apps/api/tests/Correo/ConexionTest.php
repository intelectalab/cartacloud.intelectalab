<?php

use Core\Notify\Conexion;
use Core\Notify\Correo;
use Core\Notify\Mensaje;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Correo\Buzon;
use Tests\Correo\SmtpFalso;
use Tests\Interno\Equipo;

beforeEach(fn () => Equipo::preparar());

const POR_API = ['modo' => 'api', 'secreto' => Buzon::CLAVE, 'remitente' => 'hola@ejemplo.com', 'nombre' => 'La Empresa', 'correo_de_prueba' => 'yo@ejemplo.com'];
const POR_SMTP = [...POR_API, 'modo' => 'smtp', 'usuario' => 'cuenta@ejemplo.com', 'puerto' => 587];

function conectarCorreo(array $datos)
{
    return Equipo::pide('POST', 'correo/conexion', $datos);
}

it('prueba la clave, la guarda cifrada y nunca la devuelve', function () {
    Buzon::acepta();
    Equipo::pide('GET', 'correo')->assertOk()->assertExactJson(['conexion' => null, 'mi_correo' => 'geral@ejemplo.com', 'detenidos' => 0]);
    conectarCorreo(POR_API)->assertNoContent();

    Http::assertSent(fn ($peticion): bool => $peticion['Recipients']['To'] === ['yo@ejemplo.com']);
    $vista = Equipo::pide('GET', 'correo')->assertJson(['conexion' => ['modo' => 'api', 'remitente' => 'hola@ejemplo.com', 'nombre' => 'La Empresa', 'sirve' => true]]);
    expect($vista->getContent())->not->toContain(Buzon::CLAVE)->not->toContain('secreto')
        ->and(DB::table('nucleo.correo_conexion')->value('secreto'))->not->toContain(Buzon::CLAVE)
        ->and(DB::table('nucleo.operador_accion')->where('accion', 'correo.conectar')->value('detalle'))->not->toContain(Buzon::CLAVE);
});

it('si la prueba falla no guarda nada y conserva la anterior', function (int $estado, string $codigo, string $campo) {
    Buzon::conectar();
    Buzon::rechaza($estado, $codigo);
    $respuesta = conectarCorreo([...POR_API, 'nombre' => 'Otro'])->assertUnprocessable()->assertJsonStructure(['campos' => [$campo]]);
    expect($respuesta->json("campos.$campo"))->toContain('No se guardó nada.')->and(Conexion::vigente()->nombre)->toBe('La Empresa');
})->with([[401, 'unauthenticated', 'secreto'], [409, 'domain_not_verified', 'remitente'], [403, 'recipient_not_allowed_on_plan', 'correo_de_prueba'], [503, 'api_outcome_unknown', 'secreto']]);

it('acepta los datos SMTP', function () {
    $smtp = SmtpFalso::instalar();
    conectarCorreo([...POR_API, 'modo' => 'smtp'])->assertUnprocessable()->assertJsonStructure(['campos' => ['usuario', 'puerto']]);
    conectarCorreo([...POR_SMTP, 'puerto' => 25])->assertUnprocessable();
    conectarCorreo(POR_SMTP)->assertNoContent();
    expect($smtp->recibidos)->toHaveCount(1)->and(Conexion::vigente()->only(['modo', 'usuario', 'puerto']))->toBe(['modo' => 'smtp', 'usuario' => 'cuenta@ejemplo.com', 'puerto' => 587]);

    $smtp->fallaAlConectar = 535;
    conectarCorreo(POR_SMTP)->assertUnprocessable()->assertJsonStructure(['campos' => ['secreto']]);
});

it('cambia el remitente sin volver a pedir la clave, pero no la reutiliza para otra cuenta', function () {
    Buzon::acepta();
    conectarCorreo([...POR_API, 'secreto' => null])->assertUnprocessable()->assertJsonStructure(['campos' => ['secreto']]);
    Buzon::conectar();
    conectarCorreo([...POR_API, 'secreto' => null, 'nombre' => 'Nuevo nombre'])->assertNoContent();
    expect(Conexion::vigente()->datos()->secreto)->toBe(Buzon::CLAVE)->and(Conexion::vigente()->nombre)->toBe('Nuevo nombre')
        ->and(DB::table('nucleo.correo_conexion')->whereNotNull('retirada_en')->value('secreto'))->toBeNull();
    conectarCorreo([...POR_SMTP, 'secreto' => null])->assertUnprocessable()->assertJsonStructure(['campos' => ['secreto']]);
});

it('se apaga con motivo y muestra lo que salió sin su contenido', function () {
    Buzon::conectar();
    Buzon::rechaza(403, 'forbidden');
    Correo::encolar('uno', 'acceso', new Mensaje('rosa@ejemplo.com', 'Asunto', ['Secreto']));
    Correo::encolar('dos', 'interesado', new Mensaje('luis@ejemplo.com', 'Asunto', ['Secreto']));
    DB::table('nucleo.correo_envio')->where('clave', 'dos')->update(['proximo_intento_en' => now()->addHour()]);
    $this->artisan('correo:enviar')->assertSuccessful();

    $fallidos = Equipo::pide('GET', 'correo/envios?estado=fallido')->assertOk()->assertJsonCount(1, 'datos')->assertJsonPath('datos.0.destino', 'r***@ejemplo.com');
    expect($fallidos->json('datos.0.motivo'))->toContain('permiso')->and($fallidos->getContent())->not->toContain('Secreto');
    Equipo::pide('GET', 'correo/envios?estado=por_salir')->assertJsonCount(1, 'datos')->assertJsonPath('datos.0.tipo', 'interesado');
    Equipo::pide('GET', 'correo/envios?estado=otro')->assertUnprocessable();
    DB::table('nucleo.correo_envio')->where('clave', 'dos')->update(['proximo_intento_en' => now()->subHour()]);
    Equipo::pide('GET', 'correo')->assertJson(['detenidos' => 1]);

    Equipo::pide('POST', 'correo/apagado')->assertUnprocessable();
    Equipo::pide('POST', 'correo/apagado', ['motivo' => 'Cambio de cuenta'])->assertNoContent();
    expect(Correo::activo())->toBeFalse()->and(DB::table('nucleo.correo_conexion')->value('secreto'))->toBeNull();
    $this->withToken('x')->getJson('v1/backoffice/correo')->assertUnauthorized();
});
