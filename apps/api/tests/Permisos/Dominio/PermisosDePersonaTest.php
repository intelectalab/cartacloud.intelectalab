<?php

use Pos\Domain\Permisos\AjustesDeSeguridad;
use Pos\Domain\Permisos\Asignacion;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Permisos\PermisosDePersona;
use Pos\Domain\Permisos\ReglasDeEntrega;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Domain\Permisos\Topes;

const MIRAFLORES = 1;
const SURCO = 2;

function conRol(RolDeFabrica $rol, ?int $localId): Asignacion
{
    return new Asignacion(array_search($rol, RolDeFabrica::cases(), true) + 1, $localId, $rol->capacidades(), $rol->topes());
}

function persona(Asignacion ...$asignaciones): PermisosDePersona
{
    return new PermisosDePersona(array_values($asignaciones));
}

function puedeEntregar(PermisosDePersona $quien, RolDeFabrica $rol, ?int $localId): bool
{
    return ReglasDeEntrega::permiten($quien, $localId, $rol->capacidades(), $rol->topes());
}

it('cada rol de fábrica lleva exactamente sus permisos', function (RolDeFabrica $rol, int $cantidad, array $tiene, array $noTiene) {
    $codigos = array_map(fn (Capacidad $capacidad) => $capacidad->value, $rol->capacidades());

    expect($codigos)->toHaveCount($cantidad)
        ->and(array_unique($codigos))->toHaveCount($cantidad)
        ->and(array_diff($tiene, $codigos))->toBe([])
        ->and(array_intersect($noTiene, $codigos))->toBe([]);
})->with([
    'cajero' => [RolDeFabrica::Cajero, 12, ['venta.cobrar', 'turno.cerrar', 'agotado.marcar'], ['descuento.sobre_tope', 'comprobante.anular']],
    'mozo' => [RolDeFabrica::Mozo, 7, ['pedido.tomar', 'precuenta.imprimir'], ['venta.cobrar', 'agotado.marcar']],
    'cocina' => [RolDeFabrica::Cocina, 2, ['receta.ver', 'agotado.marcar'], ['receta.ver_costo']],
    'supervisor' => [RolDeFabrica::Supervisor, 22, ['cortesia.aplicar', 'inventario.contar', 'reporte.operativo'], ['comprobante.anular', 'reporte.financiero', 'compra.registrar']],
    'administrador' => [RolDeFabrica::Administrador, 38, ['comprobante.anular', 'usuario.gestionar'], ['rol.gestionar', 'datos.exportar', 'franquicia.gestionar']],
    'dueño' => [RolDeFabrica::Dueno, 41, ['rol.gestionar', 'datos.exportar'], []],
]);

it('solo el cajero empieza con un faltante permitido', function () {
    $topes = array_map(fn (RolDeFabrica $rol) => $rol->topes(), RolDeFabrica::cases());

    expect($topes)->toEqual([new Topes(0, 0, 500), new Topes, new Topes, new Topes, new Topes, new Topes]);
});

it('un rol vale solo en su local', function () {
    $ana = persona(conRol(RolDeFabrica::Supervisor, MIRAFLORES), conRol(RolDeFabrica::Cajero, SURCO));

    expect($ana->tiene(Capacidad::ItemAnularEnviado, MIRAFLORES))->toBeTrue()
        ->and($ana->tiene(Capacidad::ItemAnularEnviado, SURCO))->toBeFalse()
        ->and($ana->tiene(Capacidad::VentaCobrar, SURCO))->toBeTrue()
        ->and($ana->tiene(Capacidad::VentaCobrar, 99))->toBeFalse();
});

it('un permiso de toda la empresa no sirve desde un solo local', function () {
    $deSurco = persona(conRol(RolDeFabrica::Administrador, SURCO));
    $deTodo = persona(conRol(RolDeFabrica::Administrador, null));

    expect($deSurco->tiene(Capacidad::CatalogoEditar, SURCO))->toBeFalse()
        ->and($deSurco->tieneEnAlgunLugar(Capacidad::CatalogoEditar))->toBeFalse()
        ->and($deSurco->tiene(Capacidad::ReporteFinanciero, SURCO))->toBeTrue()
        ->and($deSurco->tiene(Capacidad::ReporteFinanciero, null))->toBeFalse()
        ->and($deTodo->tiene(Capacidad::CatalogoEditar, null))->toBeTrue()
        ->and($deTodo->tiene(Capacidad::ReporteFinanciero, 99))->toBeTrue();
});

it('suma permisos y aplica el tope más alto', function () {
    $persona = persona(
        new Asignacion(7, null, [Capacidad::RecetaVer], new Topes(500, 0, 900)),
        new Asignacion(8, SURCO, [Capacidad::VentaCobrar], new Topes(1000, 200, 100)),
    );

    expect($persona->capacidadesEn(SURCO))->toBe([Capacidad::RecetaVer, Capacidad::VentaCobrar])
        ->and($persona->topesEn(SURCO))->toEqual(new Topes(1000, 200, 900))
        ->and($persona->topesEn(MIRAFLORES))->toEqual(new Topes(500, 0, 900));
});

it('sin asignaciones no tiene nada', function () {
    expect(persona()->capacidadesEn(SURCO))->toBe([])
        ->and(persona()->topesEn(SURCO))->toEqual(new Topes)
        ->and(persona()->tieneEnAlgunLugar(Capacidad::MesaAbrir))->toBeFalse();
});

it('nadie entrega un rol mayor que el suyo', function () {
    $administrador = persona(conRol(RolDeFabrica::Administrador, null));
    $deSurco = persona(conRol(RolDeFabrica::Administrador, SURCO));

    expect(puedeEntregar($administrador, RolDeFabrica::Supervisor, SURCO))->toBeTrue()
        ->and(puedeEntregar($administrador, RolDeFabrica::Cajero, null))->toBeTrue()
        ->and(puedeEntregar($administrador, RolDeFabrica::Dueno, null))->toBeFalse()
        ->and(puedeEntregar($deSurco, RolDeFabrica::Dueno, SURCO))->toBeFalse()
        ->and(puedeEntregar($deSurco, RolDeFabrica::Cajero, SURCO))->toBeTrue()
        ->and(puedeEntregar($deSurco, RolDeFabrica::Cajero, MIRAFLORES))->toBeFalse()
        ->and(puedeEntregar($deSurco, RolDeFabrica::Cajero, null))->toBeFalse();
});

it('nadie entrega un tope mayor que el suyo, salvo quien puede pasarlo', function (Topes $topes) {
    $conTope = persona(new Asignacion(7, null, [], new Topes(1000, 1000, 1000)));
    $sinLimite = persona(conRol(RolDeFabrica::Supervisor, null));

    expect(ReglasDeEntrega::permiten($conTope, null, [], new Topes(1000, 1000, 1000)))->toBeTrue()
        ->and(ReglasDeEntrega::permiten($conTope, null, [], $topes))->toBeFalse()
        ->and(ReglasDeEntrega::permiten($sinLimite, null, [], $topes))->toBeTrue();
})->with([[new Topes(1001, 0, 0)], [new Topes(0, 1001, 0)], [new Topes(0, 0, 1001)]]);

it('rechaza topes imposibles', function (int ...$topes) {
    new Topes(...$topes);
})->with([[10_001, 0, 0], [-1, 0, 0], [0, -1, 0], [0, 0, -1]])->throws(InvalidArgumentException::class);

it('con dos roles pide PIN si alguno lo pide, y se autoriza si lo permite el rol que da el permiso', function () {
    $cerrar = Capacidad::TurnoCerrarConFaltante;
    $supervisor = new Asignacion(1, MIRAFLORES, [$cerrar], new Topes, pidePin: false, autorizaLoPropio: false);
    $mozo = new Asignacion(2, null, [Capacidad::PedidoTomar], new Topes);
    $ambos = persona($supervisor, $mozo);

    expect(persona($supervisor)->pidePin(MIRAFLORES))->toBeFalse()
        ->and($ambos->pidePin(MIRAFLORES))->toBeTrue()
        ->and(persona($supervisor)->pidePin(SURCO))->toBeTrue()
        ->and($ambos->puedeAutorizarse($cerrar, MIRAFLORES))->toBeFalse()
        ->and((new PermisosDePersona([$supervisor], new AjustesDeSeguridad(autorizaLoPropio: true)))->puedeAutorizarse($cerrar, MIRAFLORES))->toBeTrue()
        ->and((new PermisosDePersona([$mozo], new AjustesDeSeguridad(autorizaLoPropio: true)))->puedeAutorizarse($cerrar, MIRAFLORES))->toBeFalse();
});
