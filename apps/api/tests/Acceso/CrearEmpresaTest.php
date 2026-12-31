<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Acceso\Entrada;

function crearEmpresa(string $ruc, string $correo): int
{
    return Artisan::call('empresa:crear', ['ruc' => $ruc, 'razon_social' => 'Cevichería', 'nombre_del_dueno' => 'Eva', 'correo' => $correo]);
}

it('crea la empresa con su dueño, que ya puede entrar', function () {
    $dueno = DB::connection('dueno');
    $dueno->beginTransaction();
    try {
        expect(crearEmpresa('20333333333', 'eva@ejemplo.com'))->toBe(0)->and(DB::getDefaultConnection())->toBe('pgsql');
        $enlace = trim(Str::after(Artisan::output(), '#'));

        expect(fn () => crearEmpresa('20444444444', 'eva@ejemplo.com'))->toThrow('correo_en_uso')
            ->and(DB::getDefaultConnection())->toBe('pgsql')
            ->and($dueno->table('empresa')->where('ruc', '20444444444')->exists())->toBeFalse();

        DB::setDefaultConnection('dueno');
        $this->postJson('v1/acceso/contrasena', ['enlace' => $enlace, 'contrasena' => Entrada::CONTRASENA])->assertNoContent();
        $this->withToken(Entrada::token('Eva'))->getJson('v1/sesion')->assertOk()->assertJson(['nombre' => 'Eva', 'rol' => 'Dueño', 'locales' => []]);
    } finally {
        DB::setDefaultConnection('pgsql');
        $dueno->rollBack();
    }
});

it('rechaza datos incorrectos', function () {
    expect(crearEmpresa('123', 'eva@ejemplo.com'))->toBe(1)->and(crearEmpresa('20123456789', 'eva'))->toBe(1);
});
