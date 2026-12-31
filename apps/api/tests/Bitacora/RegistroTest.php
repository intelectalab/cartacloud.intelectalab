<?php

use Core\Audit\Bitacora;
use Core\Audit\RegistroDeBitacora;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Core\Auth\Tenancy\TenantNoFijado;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Finder\Finder;
use Tests\Bitacora\AccionDePrueba;
use Tests\Permisos\Servidor\ComoPersona;
use Tests\Permisos\Servidor\Equipo;

conDosEmpresas();

beforeEach(function () {
    Tenancy::fijar($this->a->id);
    $this->ana = Equipo::persona('ana');
    $this->ultimo = fn () => RegistroDeBitacora::query()->orderByDesc('id')->firstOrFail();
});

afterEach(fn () => PersonaActual::olvidar());

it('guarda quién, qué, sobre qué, dónde y cuándo', function () {
    PersonaActual::fijar($this->ana);
    Bitacora::registrar(AccionDePrueba::VerReceta, 'receta', 15, ['versión' => 'Ñoquis'], $this->a->localId);

    $registro = ($this->ultimo)();
    expect($registro->only(['tenant_id', 'usuario_id', 'accion', 'objeto_tipo', 'objeto_id', 'detalle', 'local_id', 'ip']))->toBe([
        'tenant_id' => $this->a->id, 'usuario_id' => $this->ana, 'accion' => 'receta.ver', 'objeto_tipo' => 'receta',
        'objeto_id' => '15', 'detalle' => ['versión' => 'Ñoquis'], 'local_id' => $this->a->localId, 'ip' => null,
    ])->and(DB::scalar('select creado_en = now() from auditoria where id = ?', [$registro->id]))->toBeTrue();
});

it('guarda la dirección de red solo cuando llega por la API', function () {
    ComoPersona::$empresaId = $this->a->id;
    ComoPersona::$personaId = $this->ana;
    Route::middleware([ComoPersona::class, 'api'])->get('v1/receta', function () {
        Bitacora::registrar(AccionDePrueba::VerReceta, 'receta', 15);

        return [];
    });
    $this->getJson('v1/receta', ['REMOTE_ADDR' => '10.0.0.7'])->assertOk();
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.8'])->getJson('v1/receta')->assertOk();

    Tenancy::fijar($this->a->id);
    expect(($this->ultimo)()->only(['ip', 'usuario_id']))->toBe(['ip' => '10.0.0.8', 'usuario_id' => $this->ana]);
});

it('una acción del sistema queda sin persona', function () {
    Bitacora::registrar(AccionDePrueba::VerReceta, 'receta', 'abc');

    expect(($this->ultimo)()->only(['usuario_id', 'detalle']))->toBe(['usuario_id' => null, 'detalle' => null]);
});

it('si la acción se cancela, su registro también', function () {
    $antes = RegistroDeBitacora::count();
    try {
        DB::transaction(function () {
            Bitacora::registrar(AccionDePrueba::VerReceta, 'receta', 1);
            throw new RuntimeException;
        });
    } catch (RuntimeException) {
    }

    expect(RegistroDeBitacora::count())->toBe($antes);
});

it('sin empresa no registra nada', function () {
    Tenancy::olvidar();
    Bitacora::registrar(AccionDePrueba::VerReceta, 'receta', 1);
})->throws(TenantNoFijado::class);

it('cada empresa ve solo su bitácora', function () {
    Bitacora::registrar(AccionDePrueba::VerReceta, 'receta', 777);

    expect(Tenancy::ejecutarComo($this->b->id, fn () => RegistroDeBitacora::query()->where('objeto_id', '777')->count()))->toBe(0);
});

it('un registro no se modifica ni se borra', function (Closure $cambio) {
    Bitacora::registrar(AccionDePrueba::VerReceta, 'receta', 1);
    $registro = ($this->ultimo)();

    expect(fn () => DB::transaction(fn () => $cambio($registro)))->toThrow(QueryException::class);
})->with([
    'modificar' => [fn (RegistroDeBitacora $registro) => $registro->update(['accion' => 'otra'])],
    'borrar' => [fn (RegistroDeBitacora $registro) => $registro->delete()],
]);

it('solo el registro único escribe en la bitácora', function () {
    $raiz = dirname(base_path(), 2);
    $archivos = Finder::create()->files()->name('*.php')->in(["$raiz/core", "$raiz/pos", app_path()])->notPath('#^audit/#')
        ->contains('/(?<!p\.momento = \')\bauditoria\b|RegistroDeBitacora::(query|create|insert)|new RegistroDeBitacora/');

    expect(array_keys(iterator_to_array($archivos)))->toBe([]);
});
