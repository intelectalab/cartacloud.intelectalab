<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Pos\Application\Permisos\AdministrarAsignaciones;
use Pos\Application\Permisos\AdministrarRoles;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Domain\Permisos\Topes;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Permisos\Persona;
use Pos\Infrastructure\Permisos\Rol;
use Pos\Infrastructure\Permisos\RolesGuardados;
use Tests\Permisos\Servidor\Equipo;

conDosEmpresas();

beforeEach(function () {
    Equipo::crearRoles($this->a->id);
    Tenancy::fijar($this->a->id);
    $this->surco = Local::query()->create(['nombre' => 'Surco', 'direccion' => 'x'])->id;
    $this->dueno = Equipo::persona('luis', RolDeFabrica::Dueno);
    $this->administrador = Equipo::persona('carla', RolDeFabrica::Administrador);
    $this->nuevo = Equipo::persona('ana');
    $this->roles = app(AdministrarRoles::class);
    $this->asignaciones = app(AdministrarAsignaciones::class);
    $this->permisos = fn (int $persona) => app(AsignacionesGuardadas::class)->permisosDe($persona);
    $this->copia = function (RolDeFabrica $rol, string $nombre): int {
        Equipo::como($this->dueno, fn () => $this->roles->copiar(Equipo::rol($rol), $nombre));

        return Rol::query()->where('nombre', $nombre)->valueOrFail('id');
    };
});

it('asigna un rol y surte efecto solo en ese local', function () {
    $resultado = Equipo::como($this->administrador, fn () => $this->asignaciones->asignar($this->nuevo, $this->surco, Equipo::rol(RolDeFabrica::Supervisor)));

    expect($resultado)->toBe('hecho')
        ->and(($this->permisos)($this->nuevo)->tiene(Capacidad::ItemAnularEnviado, $this->surco))->toBeTrue()
        ->and(($this->permisos)($this->nuevo)->tiene(Capacidad::ItemAnularEnviado, $this->a->localId))->toBeFalse();
});

it('un rol de toda la empresa alcanza a un local nuevo', function () {
    $nuevoLocal = Local::query()->create(['nombre' => 'Ate', 'direccion' => 'x'])->id;

    expect(($this->permisos)($this->dueno)->tiene(Capacidad::VentaCobrar, $nuevoLocal))->toBeTrue();
});

it('rechaza asignaciones indebidas', function (string $quien, Closure $asignar, string $esperado) {
    $this->deSurco = Equipo::persona('pedro', RolDeFabrica::Administrador, $this->surco);
    $this->cajero = Equipo::persona('rosa', RolDeFabrica::Cajero, $this->surco);

    expect(Equipo::como($this->$quien, fn () => $asignar->call($this)))->toBe($esperado);
})->with([
    'sin permiso para gestionar' => ['cajero', fn () => $this->asignaciones->asignar($this->nuevo, $this->surco, Equipo::rol(RolDeFabrica::Mozo)), 'sin_capacidad'],
    'administrador que nombra dueño' => ['administrador', fn () => $this->asignaciones->asignar($this->nuevo, null, Equipo::rol(RolDeFabrica::Dueno)), 'sin_capacidad'],
    'administrador de otro local' => ['deSurco', fn () => $this->asignaciones->asignar($this->nuevo, $this->a->localId, Equipo::rol(RolDeFabrica::Mozo)), 'sin_capacidad'],
    'administrador de un local para toda la empresa' => ['deSurco', fn () => $this->asignaciones->asignar($this->nuevo, null, Equipo::rol(RolDeFabrica::Mozo)), 'sin_capacidad'],
    'a sí mismo' => ['administrador', fn () => $this->asignaciones->asignar($this->administrador, $this->surco, Equipo::rol(RolDeFabrica::Mozo)), 'permisos_propios'],
    'administrador que quita a un dueño' => ['administrador', fn () => $this->asignaciones->retirar(Equipo::asignacion($this->dueno), 'x'), 'sin_capacidad'],
    'administrador que desactiva a un dueño' => ['administrador', fn () => $this->asignaciones->desactivar($this->dueno, 'x'), 'sin_capacidad'],
    'sin motivo' => ['dueno', fn () => $this->asignaciones->retirar(Equipo::asignacion($this->administrador), '  '), 'datos_invalidos'],
]);

it('no asigna un rol archivado ni a una persona desactivada', function () {
    $rol = ($this->copia)(RolDeFabrica::Mozo, 'Mozo que cobra');
    $archivar = Equipo::como($this->dueno, fn () => $this->roles->archivar($rol, 'ya no se usa'));
    $asignarArchivado = Equipo::como($this->dueno, fn () => $this->asignaciones->asignar($this->nuevo, $this->surco, $rol));
    $desactivar = Equipo::como($this->dueno, fn () => $this->asignaciones->desactivar($this->nuevo, 'renunció'));
    $asignarDesactivada = Equipo::como($this->dueno, fn () => $this->asignaciones->asignar($this->nuevo, $this->surco, Equipo::rol(RolDeFabrica::Mozo)));

    expect([$archivar, $asignarArchivado, $desactivar, $asignarDesactivada])
        ->toBe(['hecho', 'rol_archivado', 'hecho', 'persona_desactivada']);
});

it('desactivar quita todos los permisos al instante y guarda quién, cuándo y por qué', function () {
    Equipo::como($this->dueno, fn () => $this->asignaciones->desactivar($this->administrador, ' renunció '));
    $persona = Persona::query()->findOrFail($this->administrador);

    expect(($this->permisos)($this->administrador)->asignaciones)->toBe([])
        ->and($persona->desactivado_por)->toBe($this->dueno)
        ->and($persona->desactivado_motivo)->toBe('renunció')
        ->and($persona->desactivado_en)->not->toBeNull();
});

it('un dueño puede quitar a otro, pero nunca al último', function () {
    $otro = Equipo::persona('marta', RolDeFabrica::Dueno);
    $duenoDeSurco = Equipo::persona('jose', RolDeFabrica::Dueno, $this->surco);
    $quitar = Equipo::como($otro, fn () => $this->asignaciones->retirar(Equipo::asignacion($this->dueno), 'vendió su parte'));
    $sinPoder = Equipo::como($duenoDeSurco, fn () => $this->asignaciones->retirar(Equipo::asignacion($otro), 'x'));

    expect([$quitar, $sinPoder])->toBe(['hecho', 'sin_capacidad']);
});

it('guarda cada entrega y cada retiro de un permiso', function () {
    $rol = ($this->copia)(RolDeFabrica::Mozo, 'Mozo que cobra');
    $dar = fn () => Equipo::como($this->dueno, fn () => $this->roles->darCapacidad($rol, Capacidad::VentaCobrar));
    $retirar = fn () => Equipo::como($this->dueno, fn () => $this->roles->retirarCapacidad($rol, Capacidad::VentaCobrar, 'faltó dinero'));
    $pasos = [$dar(), $retirar(), $retirar(), $dar()];

    $historia = DB::table('rol_capacidad')->where('tenant_id', $this->a->id)->where('rol_id', $rol)
        ->where('capacidad', 'venta.cobrar')->orderBy('id')->get();
    expect($pasos)->toBe(['hecho', 'hecho', 'no_encontrado', 'hecho'])
        ->and($historia->pluck('retirada_motivo')->all())->toBe(['faltó dinero', null])
        ->and($historia->pluck('otorgada_por')->all())->toBe([$this->dueno, $this->dueno])
        ->and($historia[0]->retirada_por)->toBe($this->dueno)
        ->and(app(RolesGuardados::class)->capacidades($rol))->toContain(Capacidad::VentaCobrar);
});

it('de un rol de fábrica solo cambian los topes', function () {
    $cajero = Equipo::rol(RolDeFabrica::Cajero);
    $intentos = [
        Equipo::como($this->dueno, fn () => $this->roles->renombrar($cajero, 'Caja')),
        Equipo::como($this->dueno, fn () => $this->roles->darCapacidad($cajero, Capacidad::CortesiaAplicar)),
        Equipo::como($this->dueno, fn () => $this->roles->retirarCapacidad($cajero, Capacidad::VentaCobrar, 'x')),
        Equipo::como($this->dueno, fn () => $this->roles->archivar($cajero, 'x')),
        Equipo::como($this->dueno, fn () => $this->roles->cambiarTopes($cajero, new Topes(500, 1000, 300))),
    ];

    expect($intentos)->toBe([...array_fill(0, 4, 'rol_de_fabrica'), 'hecho'])
        ->and(Rol::query()->findOrFail($cajero)->topes())->toEqual(new Topes(500, 1000, 300));
});

it('no archiva un rol en uso ni deja que alguien cambie el suyo', function () {
    $rol = ($this->copia)(RolDeFabrica::Dueno, 'Socio');
    Equipo::como($this->dueno, fn () => $this->asignaciones->asignar($this->nuevo, null, $rol));

    expect(Equipo::como($this->dueno, fn () => $this->roles->archivar($rol, 'x')))->toBe('rol_en_uso')
        ->and(Equipo::como($this->nuevo, fn () => $this->roles->cambiarTopes($rol, new Topes(1))))->toBe('permisos_propios')
        ->and(Equipo::como($this->administrador, fn () => $this->roles->cambiarTopes($rol, new Topes(1))))->toBe('sin_capacidad');
});

it('no alcanza roles ni personas de otra empresa', function () {
    Equipo::crearRoles($this->b->id);
    [$rolAjeno, $personaAjena] = Tenancy::ejecutarComo($this->b->id, fn () => [Equipo::rol(RolDeFabrica::Mozo), Equipo::persona('ajena')]);
    $mozo = Equipo::rol(RolDeFabrica::Mozo);

    expect(fn () => Equipo::como($this->dueno, fn () => $this->roles->copiar($rolAjeno, 'Copia')))->toThrow(ModelNotFoundException::class)
        ->and(fn () => Equipo::como($this->dueno, fn () => $this->asignaciones->asignar($personaAjena, null, $mozo)))->toThrow(ModelNotFoundException::class);
});
