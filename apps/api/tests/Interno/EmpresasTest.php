<?php

use Carbon\CarbonImmutable;
use Core\Auth\Interno\EquipoInterno;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\RolDeFabrica;
use Tests\Acceso\Entrada;
use Tests\Interno\Equipo;
use Tests\Reportes\Cuenta;

conDosEmpresas();
beforeEach(fn () => Equipo::preparar());

function emitirHace(int $dias, int $localId): void
{
    $dia = CarbonImmutable::now('America/Lima')->subDays($dias)->toDateString();
    Cuenta::cobrada($localId, $dia, "$dia 18:00+00")->comprobante('03', "$dia 18:00+00", 1000, 105);
}

it('un restaurante no entra a ninguna consulta ni acción del equipo', function () {
    Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $token = Entrada::token('Ana');

    $this->withToken($token)->getJson('v1/backoffice/empresas')->assertUnauthorized();
    $this->withToken($token)->postJson("v1/backoffice/empresas/{$this->b->id}/suscripcion", ['plan' => 'cadena', 'motivo' => 'x'])->assertUnauthorized();
    $this->withToken($token)->postJson("v1/backoffice/empresas/{$this->b->id}/exportacion", ['motivo' => 'x'])->assertUnauthorized();
});

it('lista las empresas y deja la sesión sin ninguna fijada', function () {
    $ids = array_column(Equipo::pide('GET', 'empresas')->assertOk()->json('datos'), 'id');

    expect($ids)->toContain($this->a->id, $this->b->id)->and(Tenancy::estaFijado())->toBeFalse()->and(empresaEnLaBase())->toBe('')
        ->and(DB::table('venta')->count())->toBe(0);
    Equipo::pide('GET', "empresas/{$this->a->id}")->assertOk()->assertJson(['ruc' => '20111111111', 'administrador' => null, 'permite_guardar' => true]);
    Equipo::pide('GET', 'empresas/999999999')->assertNotFound();
});

it('cambia la suscripción de una sola empresa y guarda el motivo', function () {
    $uri = "empresas/{$this->a->id}/suscripcion";
    Equipo::pide('POST', $uri, ['plan' => 'cadena'])->assertUnprocessable();
    Equipo::pide('POST', $uri, ['plan' => 'local', 'motivo' => 'x'])->assertUnprocessable()->assertJsonPath('codigo', 'suscripcion_sin_cambios');
    Equipo::pide('POST', $uri, ['plan' => 'cadena', 'mensualidad_cent' => 19900, 'motivo' => 'Abrió otro local'])->assertOk()
        ->assertJson(['plan' => 'cadena', 'mensualidad_cent' => 19900, 'cambios' => [['motivo' => 'Abrió otro local', 'hecho_por' => 'Geral']]]);

    Equipo::pide('GET', "empresas/{$this->b->id}")->assertJson(['plan' => 'local', 'mensualidad_cent' => null, 'cambios' => []]);
    $enBitacora = fn (int $id) => Tenancy::ejecutarComo($id, fn () => DB::table('auditoria')->where('accion', 'suscripcion.cambiar')->count());
    expect($enBitacora($this->a->id))->toBe(1)->and($enBitacora($this->b->id))->toBe(0);
});

it('en solo lectura consulta y cierra sesión, pero no guarda', function (string $estado) {
    Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $token = Entrada::token('Ana');
    Equipo::pide('POST', "empresas/{$this->a->id}/suscripcion", ['estado_suscripcion' => $estado, 'motivo' => 'No pagó'])->assertOk();
    $crear = fn () => $this->withToken($token)->postJson('v1/categorias', ['nombre' => 'Entradas'], ['Idempotency-Key' => (string) str()->uuid()]);

    $crear()->assertStatus(423)->assertJsonPath('codigo', 'empresa_solo_lectura');
    $this->withToken($token)->getJson('v1/categorias')->assertOk();
    Equipo::pide('POST', "empresas/{$this->a->id}/suscripcion", ['estado_suscripcion' => 'en_gracia', 'motivo' => 'Prometió pagar'])->assertOk();
    $crear()->assertCreated();
    Equipo::pide('POST', "empresas/{$this->a->id}/suscripcion", ['estado_suscripcion' => $estado, 'motivo' => 'No pagó'])->assertOk();
    $this->withToken($token)->postJson('v1/sesion/cierre')->assertNoContent();
})->with(['solo_lectura', 'suspendida', 'baja']);

it('abre una empresa con su primer administrador', function () {
    $dueno = DB::connection('dueno');
    $dueno->beginTransaction();
    try {
        $datos = ['ruc' => '20555555555', 'razon_social' => 'Cevichería', 'plan' => 'local', 'nombre' => 'Eva', 'correo' => 'eva@ejemplo.com', 'estado_suscripcion' => 'prueba'];
        $creada = Equipo::pide('POST', 'empresas', $datos)->assertCreated()->json();

        expect($creada['direccion'])->toContain('/crear-contrasena#')->and($dueno->table('empresa')->where('ruc', '20555555555')->value('estado_suscripcion'))->toBe('prueba');
        Equipo::pide('POST', 'empresas', [...$datos, 'ruc' => '123'])->assertUnprocessable();
        Equipo::pide('POST', 'empresas', [...$datos, 'correo' => 'otra@ejemplo.com'])->assertConflict();
    } finally {
        $dueno->rollBack();
    }
});

it('exporta un CSV por tabla con lo de esa empresa y sin secretos', function () {
    Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('local')->where('id', $this->a->localId)->update(['direccion' => '=cmd|calc']));
    Tenancy::ejecutarComo($this->b->id, fn () => DB::table('local')->where('id', $this->b->localId)->update(['direccion' => 'Dirección ajena']));
    $archivo = Equipo::pide('POST', "empresas/{$this->a->id}/exportacion", ['motivo' => 'La pidió el dueño'])->assertOk()->baseResponse->getFile();

    $zip = new ZipArchive;
    expect($zip->open($archivo->getPathname()))->toBeTrue();
    $todo = '';
    $encabezados = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $texto = (string) $zip->getFromIndex($i);
        $todo .= $texto;
        $encabezados[$zip->getNameIndex($i)] = strtok($texto, "\r\n");
    }
    $local = $zip->getFromName('local.csv');
    $zip->close();
    unlink($archivo->getPathname());

    expect($encabezados)->toHaveKeys(['LEEME.txt', 'empresa.csv', 'local.csv', 'venta.csv', 'auditoria.csv'])->not->toHaveKey('codigo_enlace.csv')
        ->and($local)->toContain("'=cmd|calc")
        ->and($todo)->toContain('20111111111')->not->toContain('20222222222')->not->toContain('Dirección ajena')->not->toContain($this->b->ventaId)
        ->and(implode(',', array_diff_key($encabezados, ['LEEME.txt' => 1])))->not->toMatch('/token_hash|contrasena|secreto|pin_hash|pin_sal|clave_cifrada|certificado/')
        ->and(Tenancy::ejecutarComo($this->a->id, fn () => DB::table('auditoria')->where('accion', 'suscripcion.exportar_empresa')->count()))->toBe(1);
});

it('avisa del local que dejó de facturar tres días y lo cierra cuando vuelve', function () {
    EquipoInterno::ejecutar(fn () => DB::table('feriado')->update(['retirado_en' => now(), 'retirado_motivo' => 'prueba']));
    Tenancy::ejecutarComo($this->a->id, fn () => emitirHace(4, $this->a->localId));
    Tenancy::ejecutarComo($this->b->id, fn () => emitirHace(1, $this->b->localId));

    Equipo::pide('POST', 'alertas/revision')->assertOk()->assertJson(['nuevas' => 1]);
    Equipo::pide('POST', 'alertas/revision')->assertJson(['nuevas' => 0]);
    Equipo::pide('GET', 'alertas')->assertJsonCount(1, 'datos')->assertJsonPath('datos.0.empresa_id', $this->a->id)->assertJsonPath('datos.0.atendida_en', null);
    expect(DB::table('alerta_local')->count())->toBeGreaterThanOrEqual(0)->and(EquipoInterno::ejecutar(fn () => DB::table('alerta_local')->count()))->toBe(1);

    Tenancy::ejecutarComo($this->a->id, fn () => emitirHace(0, $this->a->localId));
    Equipo::pide('POST', 'alertas/revision')->assertOk();
    Equipo::pide('GET', 'alertas')->assertJsonPath('datos.0.atendida_por', 'Sistema');
});

it('no cuenta los feriados como días sin facturar', function () {
    $ayer = CarbonImmutable::now('America/Lima')->subDay()->toDateString();
    EquipoInterno::ejecutar(fn () => DB::table('feriado')->where('fecha', '<>', $ayer)->update(['retirado_en' => now(), 'retirado_motivo' => 'prueba']));
    Equipo::pide('POST', 'feriados', ['fecha' => $ayer, 'nombre' => 'Aniversario']);
    Tenancy::ejecutarComo($this->a->id, fn () => emitirHace(4, $this->a->localId));

    Equipo::pide('POST', 'alertas/revision')->assertJson(['nuevas' => 0]);
});

it('una alerta atendida guarda quién y no vuelve por el mismo motivo', function () {
    Tenancy::ejecutarComo($this->a->id, fn () => emitirHace(12, $this->a->localId));
    Equipo::pide('POST', 'alertas/revision')->assertJson(['nuevas' => 1]);
    $id = Equipo::pide('GET', 'alertas')->json('datos.0.id');

    Equipo::pide('POST', "alertas/$id/atencion", ['nota' => 'Está de vacaciones'])->assertNoContent();
    Equipo::pide('POST', 'alertas/revision')->assertJson(['nuevas' => 0]);
    Equipo::pide('GET', 'alertas')->assertJsonPath('datos.0.atendida_por', 'Geral')->assertJsonPath('datos.0.nota', 'Está de vacaciones');
    Equipo::pide('POST', 'alertas/999999999/atencion', ['nota' => 'x'])->assertNotFound();
});

it('suma los números del mes de todas las empresas', function () {
    $mes = CarbonImmutable::now('America/Lima')->format('Y-m');
    Tenancy::ejecutarComo($this->a->id, fn () => emitirHace(0, $this->a->localId));
    Equipo::pide('POST', "empresas/{$this->a->id}/suscripcion", ['mensualidad_cent' => 19900, 'motivo' => 'Precio acordado'])->assertOk();

    Equipo::pide('GET', "numeros?mes=$mes")->assertOk()->assertJson(['mes' => $mes, 'actual' => [
        'locales_activos' => 1, 'ingreso_mensual_cent' => 19900, 'empresas_sin_mensualidad' => 1, 'locales_que_se_fueron' => 0, 'comprobantes_rechazados' => 0,
    ]]);
    Equipo::pide('POST', "empresas/{$this->a->id}/suscripcion", ['estado_suscripcion' => 'baja', 'motivo' => 'Cerró'])->assertOk();
    Equipo::pide('GET', "numeros?mes=$mes")->assertJson(['actual' => ['ingreso_mensual_cent' => 0, 'locales_que_se_fueron' => 1]]);
    Equipo::pide('GET', 'numeros?mes=ayer')->assertUnprocessable();
});

it('mantiene los feriados y solo el equipo los cambia', function () {
    Equipo::pide('POST', 'feriados', ['fecha' => '2027-02-10', 'nombre' => 'Aniversario'])->assertCreated();
    Equipo::pide('POST', 'feriados', ['fecha' => '2027-02-10', 'nombre' => 'Otro'])->assertConflict();
    Equipo::pide('PATCH', 'feriados/2027-02-10', ['nombre' => 'Día local'])->assertOk();
    Equipo::pide('POST', 'feriados/2027-02-10/retiro', ['motivo' => 'Fue un error'])->assertNoContent();
    Equipo::pide('POST', 'feriados/2027-02-10/retiro', ['motivo' => 'Fue un error'])->assertNotFound();
    Equipo::pide('POST', 'feriados', ['fecha' => '2027-02-10', 'nombre' => 'De vuelta'])->assertCreated();
    expect(array_column(Equipo::pide('GET', 'feriados')->json('datos'), 'nombre', 'fecha'))->toMatchArray(['2027-02-10' => 'De vuelta', '2027-12-25' => 'Navidad']);

    EquipoInterno::olvidar();
    expect(DB::table('feriado')->where('fecha', '2027-12-25')->update(['nombre' => 'Otra']))->toBe(0);
});

it('filtra los restaurantes en el servidor', function () {
    $alta = fn (int $id, string $momento) => Tenancy::ejecutarComo($id, fn () => DB::table('empresa')->where('id', $id)->update(['creado_en' => $momento]));
    $alta($this->a->id, '2026-03-01 04:59:00+00');
    $alta($this->b->id, '2026-03-01 05:00:00+00');
    Tenancy::ejecutarComo($this->a->id, fn () => DB::table('empresa')->where('id', $this->a->id)->update(['plan' => 'cadena', 'estado_suscripcion' => 'en_gracia']));
    Tenancy::ejecutarComo($this->a->id, fn () => emitirHace(20, $this->a->localId));
    Tenancy::ejecutarComo($this->b->id, fn () => emitirHace(0, $this->b->localId));
    $quedan = fn (string $filtro): array => array_values(array_intersect(array_column(Equipo::pide('GET', "empresas?$filtro")->assertOk()->json('datos'), 'id'), [$this->a->id, $this->b->id]));

    expect($quedan('hasta=2026-02-28'))->toBe([$this->a->id])
        ->and($quedan('desde=2026-03-01&hasta=2026-03-01'))->toBe([$this->b->id])
        ->and($quedan('plan=cadena'))->toBe([$this->a->id])
        ->and($quedan('estado=en_gracia'))->toBe([$this->a->id])
        ->and($quedan('sin_facturar=si'))->toBe([$this->a->id])
        ->and($quedan('sin_facturar=no'))->toBe([$this->b->id])
        ->and($quedan('plan=cadena&sin_facturar=no'))->toBe([]);
    foreach (['plan=otro', 'estado=x', 'sin_facturar=1', 'desde=2026-03-02&hasta=2026-03-01'] as $malo) {
        Equipo::pide('GET', "empresas?$malo")->assertUnprocessable();
    }
});
