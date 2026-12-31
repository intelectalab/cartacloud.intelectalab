<?php

use Core\Audit\RegistroDeBitacora;
use Core\Auth\Tenancy\Tenancy;
use Pos\Application\Permisos\AdministrarAsignaciones;
use Pos\Application\Permisos\AdministrarRoles;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Domain\Permisos\Topes;
use Pos\Infrastructure\Permisos\Rol;
use Tests\Permisos\Servidor\Equipo;

conDosEmpresas();

beforeEach(function () {
    Equipo::crearRoles($this->a->id);
    Tenancy::fijar($this->a->id);
    $this->dueno = Equipo::persona('luis', RolDeFabrica::Dueno);
    $this->desde = RegistroDeBitacora::max('id');
    $this->hacer = fn (Closure $accion) => Equipo::como($this->dueno, $accion);
    $this->anotado = fn () => RegistroDeBitacora::query()->where('id', '>', $this->desde)->orderBy('id')->get()
        ->map(fn ($registro) => [$registro->accion, $registro->objeto_tipo, (int) $registro->objeto_id, $registro->detalle, $registro->local_id, $registro->usuario_id])->all();
});

it('cada cambio de un rol queda anotado con lo que había antes', function () {
    $roles = app(AdministrarRoles::class);
    $mozo = Equipo::rol(RolDeFabrica::Mozo);
    ($this->hacer)(fn () => $roles->copiar($mozo, 'Mozo 2'));
    $rol = Rol::query()->where('nombre', 'Mozo 2')->valueOrFail('id');
    ($this->hacer)(fn () => $roles->renombrar($rol, 'Mozo que cobra'));
    ($this->hacer)(fn () => $roles->darCapacidad($rol, Capacidad::VentaCobrar));
    ($this->hacer)(fn () => $roles->retirarCapacidad($rol, Capacidad::VentaCobrar, 'faltó dinero'));
    ($this->hacer)(fn () => $roles->cambiarTopes($rol, new Topes(500, 1000, 300)));
    ($this->hacer)(fn () => $roles->archivar($rol, 'ya no se usa'));

    $ceros = ['descuento_bp' => 0, 'cortesia_cent' => 0, 'faltante_cent' => 0];
    expect(($this->anotado)())->toEqual([
        ['rol.crear', 'rol', $rol, ['nombre' => 'Mozo 2', 'copiado_de' => $mozo], null, $this->dueno],
        ['rol.renombrar', 'rol', $rol, ['antes' => 'Mozo 2', 'despues' => 'Mozo que cobra'], null, $this->dueno],
        ['rol.dar_permiso', 'rol', $rol, ['permiso' => 'venta.cobrar'], null, $this->dueno],
        ['rol.retirar_permiso', 'rol', $rol, ['permiso' => 'venta.cobrar', 'motivo' => 'faltó dinero'], null, $this->dueno],
        ['rol.cambiar_topes', 'rol', $rol, ['antes' => $ceros, 'despues' => ['descuento_bp' => 500, 'cortesia_cent' => 1000, 'faltante_cent' => 300]], null, $this->dueno],
        ['rol.archivar', 'rol', $rol, ['motivo' => 'ya no se usa'], null, $this->dueno],
    ]);
});

it('cada cambio del acceso de una persona queda anotado', function () {
    $asignaciones = app(AdministrarAsignaciones::class);
    $ana = Equipo::persona('ana');
    $mozo = Equipo::rol(RolDeFabrica::Mozo);
    ($this->hacer)(fn () => $asignaciones->asignar($ana, $this->a->localId, $mozo));
    ($this->hacer)(fn () => $asignaciones->retirar(Equipo::asignacion($ana), 'cambió de puesto'));
    ($this->hacer)(fn () => $asignaciones->desactivar($ana, 'renunció'));

    expect(($this->anotado)())->toEqual([
        ['usuario.asignar_rol', 'usuario', $ana, ['rol_id' => $mozo], $this->a->localId, $this->dueno],
        ['usuario.retirar_rol', 'usuario', $ana, ['rol_id' => $mozo, 'motivo' => 'cambió de puesto'], $this->a->localId, $this->dueno],
        ['usuario.desactivar', 'usuario', $ana, ['motivo' => 'renunció'], null, $this->dueno],
    ]);
});

it('un intento rechazado no deja un cambio anotado', function () {
    ($this->hacer)(fn () => app(AdministrarRoles::class)->archivar(Equipo::rol(RolDeFabrica::Mozo), 'x'));

    expect(($this->anotado)())->toBe([]);
});
