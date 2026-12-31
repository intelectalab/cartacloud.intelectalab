<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Domain\Permisos\Topes;
use Pos\Infrastructure\Permisos\AsignacionDeRol;
use Pos\Infrastructure\Permisos\RolesGuardados;
use Symfony\Component\Process\Process;
use Tests\Permisos\Servidor\Equipo;

conDosEmpresas();

beforeEach(function () {
    $this->salirDeLaTransaccionDePrueba();
    Equipo::crearRoles($this->a->id);
    Tenancy::fijar($this->a->id);
    $this->duenos = [Equipo::persona('luis', RolDeFabrica::Dueno), Equipo::persona('marta', RolDeFabrica::Dueno)];
});

afterEach(fn () => DB::connection('dueno')->transaction(function ($dueno) {
    $dueno->select("select set_config('app.tenant_id', ?, true)", [(string) $this->a->id]);
    foreach (['lista_precio', 'usuario_local', 'rol_capacidad', 'rol', 'usuario'] as $tabla) {
        $dueno->table($tabla)->where('tenant_id', $this->a->id)->delete();
    }
}));

function retirarDueno(int $quien, int $aQuien, string $espera = ''): Process
{
    return new Process([PHP_BINARY, __DIR__.'/retirar-dueno.php', (string) test()->a->id, (string) $quien, (string) $aQuien, $espera], timeout: 20);
}

function duenosVigentes(): int
{
    return AsignacionDeRol::query()->where('rol_id', Equipo::rol(RolDeFabrica::Dueno))->whereNull('retirada_en')->count();
}

it('si dos dueños se retiran entre sí a la vez, queda uno', function () {
    [$luis, $marta] = $this->duenos;
    $primero = retirarDueno($luis, $marta, 'espera');
    $primero->start();
    $entro = $primero->waitUntil(fn (string $tipo, string $salida) => str_contains($salida, 'dentro'));
    expect($entro)->toBeTrue($primero->getOutput().$primero->getErrorOutput());
    $segundo = retirarDueno($marta, $luis);
    $segundo->run();
    $primero->wait();

    expect($primero->getOutput())->toBe("dentro\nhecho\n")
        ->and($segundo->getOutput())->toBe("sin_capacidad\n")
        ->and(duenosVigentes())->toBe(1);
});

it('quien iguala al dueño tampoco puede quitar al último', function () {
    [$luis, $marta] = $this->duenos;
    $copia = app(RolesGuardados::class)->crear('Socio', Capacidad::cases(), new Topes, null);
    $socio = Equipo::persona('jose');
    AsignacionDeRol::query()->create(['usuario_id' => $socio, 'rol_id' => $copia->id]);

    $primero = retirarDueno($socio, $marta);
    $primero->run();
    $segundo = retirarDueno($socio, $luis);
    $segundo->run();

    expect([$primero->getOutput(), $segundo->getOutput(), duenosVigentes()])->toBe(["hecho\n", "ultimo_dueno\n", 1]);
});
