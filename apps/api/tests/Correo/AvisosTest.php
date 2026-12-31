<?php

use Carbon\CarbonImmutable;
use Core\Auth\Acceso\Accesos;
use Core\Auth\Interno\EquipoInterno;
use Core\Auth\Tenancy\Tenancy;
use Core\Notify\Despachar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Costeo\Calendario;
use Tests\Acceso\Entrada;
use Tests\Correo\Buzon;
use Tests\Interno\Equipo;
use Tests\Reportes\Cuenta;

conDosEmpresas();
beforeEach(function () {
    Equipo::preparar();
    Buzon::acepta();
});

/** @return list<array{0: string, 1: string}> */
function correosQueSalen(): array
{
    app(Despachar::class)->pendientes();

    return Http::recorded()->map(fn (array $par): array => [$par[0]['Recipients']['To'][0], $par[0]['Content']['Body'][1]['Content']])->values()->all();
}

it('envía el enlace de acceso y también lo muestra', function () {
    Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $caro = Entrada::persona($this->a->id, 'Caro', RolDeFabrica::Cajero, $this->a->localId);
    $token = Entrada::token('Ana');
    $dar = fn () => $this->withToken($token)->postJson("v1/usuarios/$caro/acceso", ['correo' => Entrada::correo('Caro')], ['Idempotency-Key' => (string) str()->uuid()])->assertCreated();
    expect($dar()->json('por_correo'))->toBeFalse()->and(correosQueSalen())->toBe([]);

    Buzon::conectar();
    $respuesta = $dar()->assertJson(['por_correo' => true]);
    [[$destino, $texto]] = correosQueSalen();
    expect($destino)->toBe(Entrada::correo('Caro'))->and($texto)->toContain('/crear-contrasena#'.$respuesta->json('enlace'));
});

it('envía la invitación al equipo interno', function () {
    Buzon::conectar();
    $respuesta = Equipo::pide('POST', 'equipo', ['nombre' => 'Luis', 'correo' => 'luis@ejemplo.com'])->assertCreated()->assertJson(['por_correo' => true]);
    [[$destino, $texto]] = correosQueSalen();
    expect($destino)->toBe('luis@ejemplo.com')->and($texto)->toContain($respuesta->json('direccion'));
});

it('si no se guarda el enlace tampoco sale el correo', function () {
    $caro = Entrada::persona($this->a->id, 'Caro', RolDeFabrica::Cajero, $this->a->localId);
    Buzon::conectar();
    try {
        DB::transaction(function () use ($caro): never {
            Tenancy::ejecutarComo($this->a->id, fn () => Accesos::crearEnlace($caro, 'caro2@ejemplo.com'));
            throw new RuntimeException('falla');
        });
    } catch (RuntimeException) {
    }
    expect(correosQueSalen())->toBe([]);
});

it('avisa al equipo de un interesado sin su teléfono', function () {
    Buzon::conectar();
    $datos = ['nombre' => 'Rosa', 'local_nombre' => 'El Sabor', 'telefono' => '987654321', 'origen' => 'contacto', 'consentimiento_contacto' => true];
    $this->postJson('v1/prospectos', [...$datos, 'sitio_web' => 'robot'])->assertStatus(202);
    $this->postJson('v1/prospectos', $datos)->assertStatus(202);
    $salieron = correosQueSalen();
    expect($salieron)->toHaveCount(1)->and($salieron[0][0])->toBe('geral@ejemplo.com')->and($salieron[0][1])->toContain('Rosa, de El Sabor,')->not->toContain('987654321');
});

it('avisa una vez por los locales que dejaron de facturar', function () {
    Buzon::conectar();
    EquipoInterno::ejecutar(fn () => DB::table('feriado')->update(['retirado_en' => now(), 'retirado_motivo' => 'prueba']));
    Tenancy::ejecutarComo($this->a->id, function () {
        $dia = CarbonImmutable::now('America/Lima')->subDays(6)->toDateString();
        Cuenta::cobrada($this->a->localId, $dia, "$dia 18:00+00")->comprobante('03', "$dia 18:00+00", 1000, 105);
    });
    $this->artisan('locales:vigilar', ['--tenant' => (string) $this->a->id])->assertSuccessful();
    $this->artisan('locales:vigilar', ['--tenant' => (string) $this->a->id])->assertSuccessful();
    $salieron = correosQueSalen();
    expect($salieron)->toHaveCount(1)->and($salieron[0][0])->toBe('geral@ejemplo.com')->and($salieron[0][1])->toContain('Un local dejó de emitir', '/alertas');
});

it('envía el resumen al dueño una sola vez por día', function () {
    Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    Entrada::persona($this->b->id, 'Beto', RolDeFabrica::Dueno);
    Buzon::conectar();
    Tenancy::ejecutarComo($this->a->id, function () {
        $ayer = CarbonImmutable::parse(Calendario::diaOperativo($this->a->localId))->subDay()->toDateString();
        Cuenta::cobrada($this->a->localId, $ayer, "$ayer 18:30+00")->con(null, 'Lomo saltado', 1, 10000, 1050);
    });
    foreach ([$this->a->id, $this->a->id, $this->b->id] as $empresa) {
        $this->artisan('pronostico:calcular', ['--tenant' => (string) $empresa])->assertSuccessful();
    }
    $salieron = correosQueSalen();
    expect($salieron)->toHaveCount(1)->and($salieron[0][0])->toBe(Entrada::correo('Ana'))->and($salieron[0][1])->toContain('S/ 100.00');
});
