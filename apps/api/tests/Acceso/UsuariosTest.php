<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pos\Domain\Permisos\RolDeFabrica;
use Tests\Acceso\Entrada;
use Tests\Permisos\Servidor\Equipo;

conDosEmpresas();

beforeEach(function () {
    $this->ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $this->luis = Entrada::persona($this->a->id, 'Luis', RolDeFabrica::Administrador);
    $this->caja = Entrada::persona($this->a->id, 'Caro', RolDeFabrica::Cajero, $this->a->localId);
    $this->ajena = Entrada::persona($this->b->id, 'Beto', RolDeFabrica::Dueno);
});

function hacer(string $nombre, string $metodo, string $ruta, array $datos = []): TestResponse
{
    return test()->withToken(Entrada::token($nombre))->json($metodo, "v1/$ruta", $datos, ['Idempotency-Key' => (string) Str::uuid()]);
}

function rolDeA(RolDeFabrica $rol): int
{
    return Tenancy::ejecutarComo(test()->a->id, fn () => Equipo::rol($rol));
}

it('crea, busca, edita y muestra personas', function () {
    $id = hacer('Ana', 'POST', 'usuarios', ['nombre' => 'Rosa', 'usuario_pos' => 'rosa'])->assertCreated()
        ->assertJson(['nombre' => 'Rosa', 'activo' => true, 'asignaciones' => []])->json('id');
    hacer('Ana', 'PATCH', "usuarios/$id", ['puesto' => 'Mozo'])->assertOk()->assertJson(['puesto' => 'Mozo', 'nombre' => 'Rosa', 'correo' => null]);
    hacer('Ana', 'GET', 'usuarios?q=ros')->assertOk()->assertJsonPath('datos.*.id', [$id]);
    hacer('Ana', 'GET', 'usuarios?q=%25')->assertJsonPath('datos', []);
    hacer('Ana', 'POST', 'usuarios', ['nombre' => 'Otra', 'usuario_pos' => 'rosa'])->assertConflict()->assertJsonPath('codigo', 'ya_existe')
        ->assertJsonPath('campos', ['usuario_pos' => 'Ya está en uso. Escribe otro.']);
    hacer('Ana', 'GET', "usuarios/{$this->caja}")->assertJsonPath('asignaciones.0.rol', 'Cajero')->assertJsonPath('asignaciones.0.local', 'Centro')
        ->assertJsonPath('correo', 'caro@ejemplo.com');
});

it('quien no gestiona usuarios no entra', function () {
    hacer('Caro', 'GET', 'usuarios')->assertForbidden();
    hacer('Caro', 'GET', 'roles')->assertForbidden();
    hacer('Caro', 'POST', "usuarios/{$this->ana}/acceso", ['correo' => 'ana@ejemplo.com'])->assertForbidden();
});

it('quien administra un local ve y cambia de rol solo a las personas de ese local', function () {
    $surco = Tenancy::ejecutarComo($this->a->id, fn () => DB::table('local')->insertGetId(['tenant_id' => $this->a->id, 'nombre' => 'Surco', 'direccion' => 'x']));
    Entrada::persona($this->a->id, 'Nora', RolDeFabrica::Administrador, $this->a->localId);
    $ajeno = Entrada::persona($this->a->id, 'Sergio', RolDeFabrica::Mozo, $surco);
    hacer('Ana', 'POST', "usuarios/{$this->caja}/asignaciones", ['rol_id' => rolDeA(RolDeFabrica::Mozo), 'local_id' => $surco])->assertCreated();

    hacer('Nora', 'GET', 'usuarios')->assertOk()->assertJsonPath('datos.*.nombre', ['Caro', 'Nora'])->assertJsonPath('datos.0.asignaciones.*.local', ['Centro']);
    $asignacion = hacer('Nora', 'GET', "usuarios/{$this->caja}")->assertOk()->assertJson(['correo' => null, 'documento' => null])->json('asignaciones.0.id');
    hacer('Nora', 'GET', "usuarios/$ajeno")->assertNotFound();
    hacer('Nora', 'GET', "usuarios/{$this->ana}")->assertNotFound();
    hacer('Nora', 'GET', 'roles')->assertOk();

    hacer('Nora', 'POST', "asignaciones/$asignacion/retiro", ['motivo' => 'Cambia de puesto'])->assertNoContent();
    hacer('Nora', 'POST', "usuarios/{$this->caja}/asignaciones", ['rol_id' => rolDeA(RolDeFabrica::Mozo), 'local_id' => $this->a->localId])->assertCreated();
    hacer('Nora', 'PATCH', "usuarios/{$this->caja}", ['nombre' => 'X'])->assertForbidden();
});

it('no toca personas ni roles de otra empresa', function () {
    $rolAjeno = Tenancy::ejecutarComo($this->b->id, fn () => Equipo::rol(RolDeFabrica::Mozo));
    hacer('Ana', 'GET', "usuarios/{$this->ajena}")->assertNotFound();
    hacer('Ana', 'PATCH', "usuarios/{$this->ajena}", ['nombre' => 'X'])->assertNotFound();
    hacer('Ana', 'POST', "usuarios/{$this->ajena}/acceso", ['correo' => 'x@ejemplo.com'])->assertNotFound();
    hacer('Ana', 'POST', "usuarios/{$this->ajena}/baja", ['motivo' => 'x'])->assertNotFound();
    hacer('Ana', 'POST', "usuarios/{$this->luis}/asignaciones", ['rol_id' => $rolAjeno])->assertNotFound();
    hacer('Ana', 'PATCH', "roles/$rolAjeno", ['tope_cortesia_cent' => 1])->assertNotFound();
});

it('un administrador no se apodera del dueño', function () {
    hacer('Luis', 'POST', "usuarios/{$this->ana}/acceso", ['correo' => 'ana@ejemplo.com'])->assertForbidden();
    hacer('Luis', 'PATCH', "usuarios/{$this->ana}", ['nombre' => 'X'])->assertForbidden();
    hacer('Luis', 'POST', "usuarios/{$this->luis}/asignaciones", ['rol_id' => rolDeA(RolDeFabrica::Dueno)])->assertConflict();
    hacer('Luis', 'POST', "usuarios/{$this->luis}/acceso", ['correo' => 'luis@ejemplo.com'])->assertConflict()->assertJsonPath('codigo', 'permisos_propios');
    hacer('Luis', 'POST', "usuarios/{$this->caja}/acceso", ['correo' => 'caro@ejemplo.com'])->assertCreated();
});

it('desactivar cierra sus sesiones y enlaces, y reactivar devuelve la entrada', function () {
    $sesion = Entrada::token('Caro');
    $enlace = hacer('Ana', 'POST', "usuarios/{$this->caja}/acceso", ['correo' => 'caro@ejemplo.com'])->json('enlace');
    hacer('Ana', 'POST', "usuarios/{$this->caja}/baja", ['motivo' => 'Se fue'])->assertNoContent();

    $this->withToken($sesion)->getJson('v1/sesion')->assertUnauthorized();
    Entrada::entrar('Caro')->assertUnauthorized();
    $this->postJson('v1/acceso/contrasena', ['enlace' => $enlace, 'contrasena' => 'una-clave-nueva'])->assertUnprocessable();
    hacer('Ana', 'POST', "usuarios/{$this->caja}/acceso", ['correo' => 'caro@ejemplo.com'])->assertConflict();

    hacer('Ana', 'POST', "usuarios/{$this->caja}/alta")->assertNoContent();
    Entrada::entrar('Caro')->assertCreated();
    $this->withToken($sesion)->getJson('v1/sesion')->assertUnauthorized();
});

it('un correo no sirve para dos personas', function () {
    $id = hacer('Ana', 'POST', 'usuarios', ['nombre' => 'Rosa', 'usuario_pos' => 'rosa'])->json('id');
    hacer('Ana', 'POST', "usuarios/$id/acceso", ['correo' => 'BETO@ejemplo.com'])->assertConflict()->assertJsonPath('codigo', 'correo_en_uso');
    expect(DB::table('nucleo.membresia')->where('usuario_id', $id)->exists())->toBeFalse();
});

it('asigna y retira roles', function () {
    $asignar = fn () => hacer('Ana', 'POST', "usuarios/{$this->caja}/asignaciones", ['rol_id' => rolDeA(RolDeFabrica::Mozo), 'local_id' => $this->a->localId]);
    $asignar()->assertConflict()->assertJsonPath('codigo', 'ya_tiene_rol');
    $asignacion = hacer('Ana', 'GET', "usuarios/{$this->caja}")->json('asignaciones.0.id');
    hacer('Ana', 'POST', "asignaciones/$asignacion/retiro", ['motivo' => 'Cambio'])->assertNoContent();
    hacer('Ana', 'POST', "asignaciones/$asignacion/retiro", [])->assertUnprocessable();
    $asignar()->assertCreated()->assertJson(['rol' => 'Mozo', 'local' => 'Centro']);
    hacer('Ana', 'GET', "usuarios/{$this->caja}")->assertJsonCount(1, 'asignaciones')->assertJsonPath('asignaciones.0.rol', 'Mozo');
});

it('copia un rol, cambia sus topes y permisos y lo archiva', function () {
    $id = hacer('Ana', 'POST', 'roles', ['copiar_de' => rolDeA(RolDeFabrica::Mozo), 'nombre' => 'Mozo senior', 'tope_descuento_bp' => 500])
        ->assertCreated()->assertJson(['tope_descuento_bp' => 500, 'de_fabrica' => false, 'activo' => true])->assertJsonCount(7, 'capacidades')->json('id');
    hacer('Ana', 'POST', "roles/$id/permisos", ['permiso' => 'venta.cobrar'])->assertNoContent();
    hacer('Ana', 'POST', "roles/$id/permisos", ['permiso' => 'inventado'])->assertUnprocessable();
    hacer('Ana', 'POST', 'roles', ['copiar_de' => $id, 'nombre' => ' MOZO SENIOR '])->assertConflict()->assertJsonStructure(['campos' => ['nombre']]);
    expect(hacer('Ana', 'GET', 'roles')->collect('datos')->pluck('sin_tope', 'nombre')->all())
        ->toMatchArray(['Mozo senior' => [], 'Supervisor' => ['tope_descuento_bp', 'tope_cortesia_cent', 'tope_faltante_cent']]);
    hacer('Ana', 'POST', "roles/$id/permisos/retiro", ['permiso' => 'mesa.abrir', 'motivo' => 'No abre'])->assertNoContent();
    expect(hacer('Ana', 'GET', "roles/$id")->json('capacidades'))->toContain('venta.cobrar')->not->toContain('mesa.abrir');
    hacer('Ana', 'PATCH', "roles/$id", ['nombre' => 'Mozo líder', 'tope_cortesia_cent' => 1000])->assertJson(['nombre' => 'Mozo líder', 'tope_cortesia_cent' => 1000, 'tope_descuento_bp' => 500]);
    hacer('Ana', 'POST', "roles/$id/baja", ['motivo' => 'Ya no'])->assertNoContent();
    hacer('Ana', 'GET', "roles/$id")->assertJsonPath('activo', false);
});

it('de un rol de fábrica solo cambian los topes, y todo o nada', function () {
    $cajero = rolDeA(RolDeFabrica::Cajero);
    hacer('Ana', 'PATCH', "roles/$cajero", ['nombre' => 'Cajero', 'tope_descuento_bp' => 1000])->assertOk()->assertJsonPath('tope_descuento_bp', 1000);
    hacer('Ana', 'PATCH', "roles/$cajero", ['nombre' => 'Otro', 'tope_descuento_bp' => 1])->assertConflict()->assertJsonPath('codigo', 'rol_de_fabrica');
    hacer('Ana', 'GET', "roles/$cajero")->assertJson(['nombre' => 'Cajero', 'tope_descuento_bp' => 1000]);
});

it('describe los permisos en español', function () {
    hacer('Ana', 'GET', 'capacidades')->assertOk()->assertJsonCount(41, 'datos')->assertJsonStructure(['datos' => [['codigo', 'grupo', 'descripcion', 'sensible', 'alcance']]]);
});
