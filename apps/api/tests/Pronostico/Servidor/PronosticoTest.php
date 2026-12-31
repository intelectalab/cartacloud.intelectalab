<?php

use Carbon\CarbonImmutable;
use Core\Auth\Interno\EquipoInterno;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\IA\MotivoDeFallo;
use Tests\Acceso\Entrada;
use Tests\IA\Servidor\Ia;
use Tests\Reportes\Cuenta;

conDosEmpresas();
beforeEach(function () {
    EquipoInterno::ejecutar(fn () => DB::table('feriado')->update(['retirado_en' => now(), 'retirado_motivo' => 'prueba']));
    $this->hoy = Tenancy::ejecutarComo($this->a->id, fn () => Calendario::diaOperativo($this->a->localId));
    Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    Entrada::persona($this->a->id, 'Leo', RolDeFabrica::Cajero, $this->a->localId);
    $this->token = Entrada::token('Ana');
});

function dia(int $desdeHoy): string
{
    return CarbonImmutable::parse(test()->hoy)->addDays($desdeHoy)->toDateString();
}

function venderCadaDia(int $dias, array $especiales = []): void
{
    foreach (range(1, $dias) as $atras) {
        $dia = dia(-$atras);
        Cuenta::cobrada(test()->a->localId, $dia, "$dia 18:30+00")->con(null, 'Lomo saltado', 1, $especiales[$dia] ?? 10000, 1050);
    }
}

function enLaEmpresa(Closure $accion): mixed
{
    return Tenancy::ejecutarComo(test()->a->id, $accion);
}

function consultar(string $uri, ?string $token = null)
{
    return test()->withToken($token ?? test()->token)->getJson("v1/$uri");
}

it('pronostica por hora con la venta neta y guarda lo calculado', function () {
    enLaEmpresa(fn () => venderCadaDia(35));
    EquipoInterno::ejecutar(fn () => DB::table('feriado')->insert(['fecha' => dia(2), 'nombre' => 'Aniversario']));

    $dias = consultar("pronostico?local_id={$this->a->localId}")->assertOk()->assertJson(['estado' => 'listo', 'dias_que_faltan' => 0])->json('dias');
    expect($dias)->toHaveCount(14)->and($dias[0])->toMatchArray(['fecha' => dia(0), 'venta_neta_cent' => 10000, 'cuentas' => 1])
        ->and($dias[0]['franjas'])->toBe([['hora' => 13, 'venta_neta_cent' => 10000, 'cuentas' => 1]])
        ->and($dias[2])->toMatchArray(['feriado' => 'Aniversario', 'feriado_sin_comparacion' => true]);

    $this->artisan('pronostico:calcular', ['--tenant' => (string) $this->a->id])->assertSuccessful();
    $this->artisan('pronostico:calcular', ['--tenant' => (string) $this->a->id])->assertSuccessful();
    expect(enLaEmpresa(fn () => DB::table('pronostico')->count()))->toBe(14);
});

it('con pocos días dice cuántos faltan', function () {
    enLaEmpresa(fn () => venderCadaDia(10));

    consultar("pronostico?local_id={$this->a->localId}")->assertOk()->assertExactJson(['estado' => 'faltan_dias', 'dias_que_faltan' => 18, 'dias' => []]);
    consultar("personal/dotacion?local_id={$this->a->localId}")->assertOk()->assertJson(['estado' => 'faltan_ventas', 'dias_que_faltan' => 18]);
});

it('respeta el permiso, el local y el plan', function () {
    consultar("pronostico?local_id={$this->b->localId}")->assertUnprocessable();
    foreach (["pronostico?local_id={$this->a->localId}", "anomalias?local_id={$this->a->localId}", 'resumen-diario'] as $uri) {
        consultar($uri, Entrada::token('Leo'))->assertForbidden();
    }
    enLaEmpresa(fn () => DB::table('empresa')->where('id', $this->a->id)->update(['plan' => 'mostrador']));
    consultar("pronostico?local_id={$this->a->localId}")->assertOk()->assertJson(['estado' => 'no_incluido']);
    consultar('resumen-diario')->assertOk()->assertJson(['estado' => 'no_incluido']);
});

it('sugiere personas sin mostrar la venta', function () {
    enLaEmpresa(function () {
        venderCadaDia(35);
        $usuario = DB::table('usuario')->where('nombre', 'Leo')->value('id');
        foreach (range(1, 14) as $atras) {
            $dia = dia(-$atras);
            foreach (['entrada' => '16:00', 'salida' => '18:00'] as $tipo => $hora) {
                DB::table('marcacion')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $this->a->id, 'local_id' => $this->a->localId, 'usuario_id' => $usuario, 'tipo' => $tipo, 'ocurrido_en' => "$dia $hora+00"]);
            }
        }
        DB::table('turno_personal')->insert(['tenant_id' => $this->a->id, 'local_id' => $this->a->localId, 'usuario_id' => $usuario, 'fecha' => dia(1), 'inicio' => '12:30', 'fin' => '14:00', 'costo_hora_cent' => 1000]);
    });

    $respuesta = consultar("personal/dotacion?local_id={$this->a->localId}")->assertOk()->assertJson(['estado' => 'listo']);
    expect($respuesta->json('dias.1'))->toBe(['fecha' => dia(1), 'franjas' => [['hora' => 13, 'sugeridas' => 2, 'programadas' => 1]]])
        ->and($respuesta->getContent())->not->toContain('_cent');
});

it('avisa de una cifra fuera de lo habitual, se marca vista y se descarta si se corrige', function () {
    enLaEmpresa(fn () => venderCadaDia(60, [dia(-1) => 3000]));
    $calcular = fn () => $this->artisan('pronostico:calcular', ['--tenant' => (string) $this->a->id])->assertSuccessful();
    $calcular();
    $uri = "anomalias?local_id={$this->a->localId}";

    $avisos = consultar($uri)->assertOk()->json('datos');
    expect(array_column($avisos, 'tipo'))->toBe(['venta_baja', 'ticket_bajo'])->and($avisos[0])->toMatchArray(['dia' => dia(-1), 'valor' => 3000, 'habitual' => 10000, 'vista' => false]);
    $this->withToken($this->token)->postJson("v1/anomalias/{$avisos[0]['id']}/vista", [], ['Idempotency-Key' => (string) Str::uuid()])->assertNoContent();
    expect(collect(consultar($uri)->json('datos'))->firstWhere('id', $avisos[0]['id'])['vista'])->toBeTrue();

    enLaEmpresa(fn () => Cuenta::cobrada($this->a->localId, dia(-1), dia(-1).' 19:00+00')->con(null, 'Lomo saltado', 1, 7000, 735));
    $calcular();
    expect(array_column(consultar($uri)->json('datos'), 'tipo'))->toBe(['ticket_bajo']);
});

it('sin clave de IA el resumen sale con la plantilla', function () {
    enLaEmpresa(fn () => venderCadaDia(35));
    $ia = Ia::falsa();
    consultar('resumen-diario')->assertOk()->assertJson(['dia' => dia(-1), 'estado' => 'listo', 'redactado_por' => 'plantilla', 'cifras' => ['venta_neta_cent' => 10000, 'cuentas' => 1]]);
    $this->artisan('pronostico:calcular', ['--tenant' => (string) $this->a->id])->assertSuccessful();

    expect($ia->recibidas)->toBe([])->and(consultar('resumen-diario')->json('texto'))->toStartWith('Vendiste S/ 100.00 sin IGV en 1 cuenta.');
    consultar('resumen-diario?dia='.dia(0))->assertUnprocessable();
});

it('usa la redacción de la IA solo si repite las mismas cifras', function (string $texto, string $quien) {
    enLaEmpresa(fn () => venderCadaDia(35));
    Ia::guardarClave();
    $ia = Ia::falsa()->contesta(json_encode(['resumen' => $texto]));
    $this->artisan('pronostico:calcular', ['--tenant' => (string) $this->a->id])->assertSuccessful();

    $resumen = consultar('resumen-diario')->assertJson(['redactado_por' => $quien])->json('texto');
    expect($ia->recibidas[0]->texto)->toContain('S/ 100.00')->and($resumen === $texto)->toBe($quien === 'ia');
    enLaEmpresa(fn () => Cuenta::cobrada($this->a->localId, dia(-1), dia(-1).' 19:00+00')->con(null, 'Lomo saltado', 1, 7000, 735));
    consultar('resumen-diario')->assertJson(['redactado_por' => 'plantilla', 'cifras' => ['venta_neta_cent' => 17000]]);
})->with([
    'fiel' => ['Ayer vendiste S/ 100.00 sin IGV en 1 cuenta, con un promedio de S/ 100.00. Lo que más vendió fue Lomo saltado.', 'ia'],
    'con una cifra inventada' => ['Ayer vendiste S/ 900.00 en 1 cuenta.', 'plantilla'],
]);

it('si la IA falla sale la plantilla', function () {
    enLaEmpresa(fn () => venderCadaDia(35));
    Ia::guardarClave();
    Ia::falsa()->falla(MotivoDeFallo::ClaveRechazada);
    $this->artisan('pronostico:calcular', ['--tenant' => (string) $this->a->id])->assertSuccessful();

    consultar('resumen-diario')->assertJson(['redactado_por' => 'plantilla']);
});
