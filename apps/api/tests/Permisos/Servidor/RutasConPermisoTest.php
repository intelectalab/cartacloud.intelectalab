<?php

use Core\Api\OperacionEnLinea;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Pos\Api\ExigirPermiso;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Permisos\Local;
use Tests\Aislamiento\Modelos\CajaDePrueba;
use Tests\Permisos\Servidor\ComoPersona;
use Tests\Permisos\Servidor\Equipo;

conDosEmpresas();

beforeEach(function () {
    Equipo::crearRoles($this->a->id);
    Tenancy::fijar($this->a->id);
    $this->surco = Local::query()->create(['nombre' => 'Surco', 'direccion' => 'x'])->id;
    $this->ana = Equipo::persona('ana', RolDeFabrica::Supervisor, $this->a->localId);
    $this->luis = Equipo::persona('luis', RolDeFabrica::Dueno);
    Tenancy::olvidar();
    ComoPersona::$empresaId = $this->a->id;
    ComoPersona::$personaId = null;

    Route::middleware([ComoPersona::class, 'api'])->prefix('v1')->group(function () {
        Route::get('caja/{caja}', fn (string $caja) => ['caja' => $caja])
            ->middleware(ExigirPermiso::enRegistro(Capacidad::CajonAbrirSinVenta, 'caja', CajaDePrueba::class));
        Route::post('movimientos', fn () => ['persona' => PersonaActual::id()])
            ->middleware([ExigirPermiso::enLocal(Capacidad::CajaMovimiento), 'evitar-repetidos']);
        Route::get('reportes', fn () => [])->middleware(ExigirPermiso::segunLocal(Capacidad::ReporteOperativo));
        Route::get('carta', fn () => [])->middleware(ExigirPermiso::enEmpresa(Capacidad::CatalogoEditar));
    });
    $this->codigo = function (?int $persona, string $uri, ?array $datos = null, ?string $clave = null): array {
        ComoPersona::$personaId = $persona;
        $respuesta = $datos === null ? $this->getJson("v1/$uri") : $this->postJson("v1/$uri", $datos, ['Idempotency-Key' => $clave ?? (string) Str::uuid()]);

        return [$respuesta->status(), $respuesta->json('codigo')];
    };
});

it('sin persona responde 401 y no conserva a la anterior', function () {
    expect(($this->codigo)($this->luis, 'carta'))->toBe([200, null])
        ->and(PersonaActual::id())->toBeNull()
        ->and(($this->codigo)(null, 'carta'))->toBe([401, 'no_autorizado']);
});

it('comprueba el permiso en el local del registro', function () {
    $enSurco = Tenancy::ejecutarComo($this->a->id, fn () => CajaDePrueba::create(['local_id' => $this->surco, 'nombre' => 'C'])->id);

    expect(($this->codigo)($this->ana, "caja/{$this->a->cajaId}"))->toBe([200, null])
        ->and(($this->codigo)($this->ana, "caja/$enSurco"))->toBe([403, 'sin_capacidad'])
        ->and(($this->codigo)($this->luis, "caja/$enSurco"))->toBe([200, null]);
});

it('un registro ajeno, inexistente o mal escrito responde lo mismo', function () {
    foreach ([$this->b->cajaId, 999999999, 'abc', '99999999999999999999'] as $caja) {
        expect(($this->codigo)($this->ana, "caja/$caja"))->toBe([404, 'no_encontrado']);
    }
});

it('comprueba el local que llega como dato', function (Closure $local, array $deAna, array $deLuis) {
    $datos = ['local_id' => $local->call($this)];

    expect(($this->codigo)($this->ana, 'movimientos', $datos))->toBe($deAna)
        ->and(($this->codigo)($this->luis, 'movimientos', $datos))->toBe($deLuis);
})->with([
    'propio' => [fn () => $this->a->localId, [200, null], [200, null]],
    'otro de la empresa' => [fn () => $this->surco, [403, 'sin_capacidad'], [200, null]],
    'de otra empresa' => [fn () => $this->b->localId, [403, 'sin_capacidad'], [422, 'relacion_invalida']],
    'inexistente' => [fn () => 999999999, [403, 'sin_capacidad'], [422, 'relacion_invalida']],
    'vacío' => [fn () => null, [422, 'datos_invalidos'], [422, 'datos_invalidos']],
    'mal escrito' => [fn () => ['x'], [422, 'datos_invalidos'], [422, 'datos_invalidos']],
    'verdadero' => [fn () => true, [422, 'datos_invalidos'], [422, 'datos_invalidos']],
]);

it('un reporte sin local exige el permiso en toda la empresa', function () {
    expect(($this->codigo)($this->ana, "reportes?local_id={$this->a->localId}"))->toBe([200, null])
        ->and(($this->codigo)($this->ana, 'reportes'))->toBe([403, 'sin_capacidad'])
        ->and(($this->codigo)($this->ana, 'reportes?local_id='))->toBe([403, 'sin_capacidad'])
        ->and(($this->codigo)($this->luis, 'reportes'))->toBe([200, null]);
});

it('una operación sin permiso no gasta su clave', function () {
    $clave = (string) Str::uuid();
    ($this->codigo)($this->ana, 'movimientos', ['local_id' => $this->surco], $clave);

    expect(Tenancy::ejecutarComo($this->a->id, fn () => OperacionEnLinea::count()))->toBe(0)
        ->and(($this->codigo)($this->luis, 'movimientos', ['local_id' => $this->surco], $clave))->toBe([200, null])
        ->and(Tenancy::ejecutarComo($this->a->id, fn () => OperacionEnLinea::value('usuario_id')))->toBe($this->luis);
});

it('nadie recibe la respuesta de otra persona', function () {
    $clave = (string) Str::uuid();
    $datos = ['local_id' => $this->a->localId];

    expect(($this->codigo)($this->luis, 'movimientos', $datos, $clave))->toBe([200, null])
        ->and(($this->codigo)($this->ana, 'movimientos', $datos, $clave))->toBe([422, 'clave_reutilizada']);
});
