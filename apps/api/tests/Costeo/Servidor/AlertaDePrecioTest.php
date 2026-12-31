<?php

use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Application\Costeo\ConfigurarAlertaDePrecio;
use Pos\Domain\Permisos\RolDeFabrica;
use Tests\Costeo\Servidor\Cocina;
use Tests\Permisos\Servidor\Equipo;

conDosEmpresas();

beforeEach(function () {
    Equipo::crearRoles($this->a->id);
    Tenancy::fijar($this->a->id);
    $this->dueno = Equipo::persona('luis', RolDeFabrica::Dueno);
    $this->supervisor = Equipo::persona('ana', RolDeFabrica::Supervisor);
    PersonaActual::fijar($this->dueno);
    $this->pollo = Cocina::insumo('Pollo');
    $this->alerta = app(ConfigurarAlertaDePrecio::class);
    $this->subirDiezYMedio = function (): int {
        Cocina::comprar($this->a->localId, $this->pollo, 1000, 2000);

        return count(Cocina::comprar($this->a->localId, $this->pollo, 1000, 2210)->alertas);
    };
});
afterEach(fn () => PersonaActual::olvidar());

it('empieza en 10%', function () {
    expect(DB::table('empresa')->where('id', $this->a->id)->value('alerta_precio_bp'))->toBe(1000)
        ->and(($this->subirDiezYMedio)())->toBe(1);
});

it('la compra usa el porcentaje que eligió la empresa', function () {
    $this->alerta->cambiar(2000);

    expect(($this->subirDiezYMedio)())->toBe(0);
});

it('cambia solo la empresa actual y queda en la bitácora', function () {
    $this->alerta->cambiar(2000);
    $deB = Tenancy::ejecutarComo($this->b->id, fn () => DB::table('empresa')->where('id', $this->b->id)->value('alerta_precio_bp'));
    $registro = DB::table('auditoria')->where('accion', 'alerta_precio.configurar')->sole();

    expect($deB)->toBe(1000)
        ->and($registro->usuario_id)->toBe($this->dueno)
        ->and(json_decode($registro->detalle, true))->toEqual(['antes_bp' => 1000, 'despues_bp' => 2000]);
});

it('acepta de 0% a 100%', function (int $bp, string $esperado) {
    expect(Equipo::como($this->dueno, fn () => $this->alerta->cambiar($bp)))->toBe($esperado);
})->with([[-1, 'datos_invalidos'], [0, 'hecho'], [10000, 'hecho'], [10001, 'datos_invalidos']]);

it('exige permiso para cambiar la configuración', function () {
    expect(Equipo::como($this->supervisor, fn () => $this->alerta->cambiar(2000)))->toBe('sin_capacidad');
});
