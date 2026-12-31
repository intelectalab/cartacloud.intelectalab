<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Permisos\Rol;
use Pos\Infrastructure\Permisos\RolesGuardados;
use Tests\Permisos\Servidor\Equipo;

conDosEmpresas();

function estadoSql(Closure $accion): string
{
    try {
        DB::transaction($accion);

        return 'aceptado';
    } catch (QueryException $falla) {
        return (string) $falla->getCode();
    }
}

it('la lista de permisos y su alcance es la misma en el código y en la base', function () {
    $enCodigo = array_combine(
        array_map(fn (Capacidad $capacidad) => $capacidad->value, Capacidad::cases()),
        array_map(fn (Capacidad $capacidad) => $capacidad->alcance()->value, Capacidad::cases()),
    );

    expect(DB::table('capacidad')->pluck('alcance', 'codigo')->sortKeys()->all())->toBe(collect($enCodigo)->sortKeys()->all())
        ->and($enCodigo)->toHaveCount(41);
});

it('al crear una empresa aparecen sus seis roles exactos', function () {
    Equipo::crearRoles($this->a->id);

    Tenancy::ejecutarComo($this->a->id, function () {
        $roles = Rol::query()->orderBy('id')->get();
        expect($roles->pluck('nombre')->all())->toBe(['Cajero', 'Mozo', 'Cocina', 'Supervisor', 'Administrador', 'Dueño'])
            ->and($roles->every(fn (Rol $rol) => $rol->de_fabrica))->toBeTrue();
        foreach ($roles as $rol) {
            $fabrica = RolDeFabrica::from($rol->nombre);
            expect(app(RolesGuardados::class)->capacidades($rol->id))->toBe($fabrica->capacidades())
                ->and($rol->topes())->toEqual($fabrica->topes());
        }
    });
    expect(Tenancy::ejecutarComo($this->b->id, fn () => Rol::count()))->toBe(0);
});

it('si falla el alta de la empresa, tampoco quedan roles', function () {
    $falla = fn () => DB::transaction(function () {
        Equipo::crearRoles($this->a->id);
        throw new RuntimeException('falla el alta');
    });

    expect($falla)->toThrow('falla el alta')
        ->and(Tenancy::ejecutarComo($this->a->id, fn () => Rol::count()))->toBe(0);
});

it('la base rechaza topes imposibles, nombres repetidos y cambiar el origen de un rol', function () {
    Equipo::crearRoles($this->a->id);
    Tenancy::fijar($this->a->id);

    expect(estadoSql(fn () => Rol::create(['nombre' => 'X', 'tope_descuento_bp' => 25000])))->toBe('23514')
        ->and(estadoSql(fn () => Rol::create(['nombre' => 'X', 'tope_cortesia_cent' => -1])))->toBe('23514')
        ->and(estadoSql(fn () => Rol::create(['nombre' => 'X', 'tope_faltante_cent' => -1])))->toBe('23514')
        ->and(estadoSql(fn () => Rol::create(['nombre' => ' cajero '])))->toBe('23505')
        ->and(estadoSql(fn () => Rol::create(['nombre' => 'DUEÑO'])))->toBe('23505')
        ->and(estadoSql(fn () => Rol::query()->where('nombre', 'Cajero')->update(['de_fabrica' => false])))->toBe('P0001');
});
