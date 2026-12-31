<?php

use Pos\Domain\Pronostico\BuscadorDeAnomalias;
use Pos\Domain\Pronostico\CifrasDelDia;
use Pos\Domain\Pronostico\DotacionSugerida;
use Pos\Domain\Pronostico\HistoriaDelLocal;
use Pos\Domain\Pronostico\PatronHabitual;
use Pos\Domain\Pronostico\Pronostico;
use Pos\Domain\Pronostico\RedaccionFiel;
use Pos\Domain\Pronostico\TipoDeAnomalia;
use Pos\Domain\Pronostico\VentaDeHora;
use Pos\Domain\Suscripcion\LocalSinFacturar;

const HOY = '2026-12-30';

function historia(callable $venta, int $dias = 60, array $feriados = []): HistoriaDelLocal
{
    $ventas = [];
    for ($atras = 1; $atras <= $dias; $atras++) {
        $dia = new DateTimeImmutable(HOY)->modify("-$atras days");
        $valor = $venta($dia->format('Y-m-d'), (int) $dia->format('N'), $atras);
        if ($valor > 0) {
            $ventas[] = new VentaDeHora($dia->format('Y-m-d'), 13, $valor, 10);
        }
    }

    return new HistoriaDelLocal($ventas, $feriados, new DateTimeImmutable(HOY)->modify("-$dias days")->format('Y-m-d'), '2026-10-07', HOY);
}

it('dice cuántos días faltan en lugar de inventar', function () {
    $pronostico = new Pronostico(historia(fn () => 10000, 20));

    expect($pronostico->diasQueFaltan())->toBe(8)->and($pronostico->para('2026-12-31'))->toBeNull()
        ->and(new Pronostico(new HistoriaDelLocal([], [], null, '2026-10-07', HOY))->diasQueFaltan())->toBe(28);
});

it('pronostica con el mismo día de la semana y da más peso a lo reciente', function () {
    $pronostico = new Pronostico(historia(fn (string $dia, int $semana, int $atras) => $semana === 5 ? 50000 : ($atras <= 7 ? 20000 : 10000)));

    expect($pronostico->para('2027-01-01')->ventaNetaCent)->toBe(50000)
        ->and($pronostico->para('2027-01-02')->ventaNetaCent)->toBeGreaterThan(11250)->toBeLessThan(20000);
});

it('un día en que el local no abre queda en cero', function () {
    $dia = new Pronostico(historia(fn (string $dia, int $semana) => $semana === 1 ? 0 : 10000))->para('2027-01-04');

    expect($dia->ventaNetaCent)->toBe(0)->and($dia->franjas)->toBe([]);
});

it('ajusta un feriado solo si ya vivió dos parecidos', function () {
    $venta = fn (string $dia) => in_array($dia, ['2026-12-08', '2026-12-25'], true) ? 5000 : 10000;

    expect(new Pronostico(historia($venta, 60, ['2026-12-08', '2026-12-25', '2027-01-01']))->para('2027-01-01'))
        ->ventaNetaCent->toBe(5000)->feriadoSinComparacion->toBeFalse()
        ->and(new Pronostico(historia($venta, 60, ['2026-12-25', '2027-01-01']))->para('2027-01-01'))->ventaNetaCent->toBe(10000)->feriadoSinComparacion->toBeTrue();
});

it('sugiere personas con las horas marcadas y las cuentas atendidas', function () {
    $dias = array_map(fn (int $dia): string => "2026-12-$dia", range(10, 23));
    $dotacion = DotacionSugerida::desde(array_fill_keys($dias, 8 * 3600), array_fill_keys($dias, 40));

    expect($dotacion->personasPara(10))->toBe(2)->and($dotacion->personasPara(11))->toBe(3)->and($dotacion->personasPara(0))->toBe(0)
        ->and(DotacionSugerida::desde(['2026-12-10' => 3600], ['2026-12-10' => 4]))->diasQueFaltan()->toBe(13)->personasPara(10)->toBeNull();
});

it('señala solo lo que se aparta del patrón del propio local', function () {
    $buscar = fn (int $valor, array $anulaciones = [], array $feriados = []) => array_map(
        fn ($anomalia) => $anomalia->tipo,
        new BuscadorDeAnomalias(historia(fn (string $dia) => $dia === '2026-12-29' ? $valor : 10000, 60, $feriados), $anulaciones)->en('2026-12-29'),
    );

    expect($buscar(10500))->toBe([])
        ->and($buscar(4000))->toBe([TipoDeAnomalia::VentaBaja, TipoDeAnomalia::TicketBajo])
        ->and($buscar(0))->toBe([TipoDeAnomalia::VentaBaja])
        ->and($buscar(4000, feriados: ['2026-12-29']))->toBe([])
        ->and($buscar(10000, ['2026-12-29' => 3]))->toBe([])
        ->and($buscar(10000, ['2026-12-29' => 4]))->toBe([TipoDeAnomalia::AnulacionesAltas])
        ->and(PatronHabitual::de([1, 2, 3]))->toBeNull();
});

it('acepta la redacción solo si repite las mismas cifras', function (string $texto, bool $sirve) {
    expect(RedaccionFiel::acepta($texto, 'Vendiste S/ 1,250.00 en 20 cuentas.'))->toBe($sirve);
})->with([
    ['Ayer vendiste S/ 1,250.00 con 20 cuentas atendidas.', true],
    ['Ayer vendiste S/ 1,300.00 con 20 cuentas.', false],
    ['Ayer vendiste S/ 1,250.00.', false],
    ['Vendiste S/ 1,250.00 en 20 cuentas, 15% más.', false],
    ["Vendiste S/ 1,250.00 en 20 cuentas \u{1F389}", false],
    ['', false],
]);

it('escribe la plantilla con las cifras del día', function () {
    $cifras = new CifrasDelDia('2026-12-29', 125000, 20, 6250, 100000, 'Lomo saltado', 1, []);

    expect($cifras->plantilla())->toBe('Vendiste S/ 1,250.00 sin IGV en 20 cuentas. Cada cuenta dejó en promedio S/ 62.50. Son S/ 250.00 más de lo habitual para ese día de la semana. Lo que más vendió fue Lomo saltado. Se anuló 1 pedido que ya estaba en cocina.')
        ->and(new CifrasDelDia('2026-12-29', 0, 0, null, null, null, 0, [])->plantilla())->toBe('No hubo ventas registradas en el día.');
});

it('cuenta los días completos sin facturar y salta los feriados', function () {
    expect(LocalSinFacturar::dias('2026-12-22', '2026-12-26', []))->toBe(3)
        ->and(LocalSinFacturar::dias('2026-12-22', '2026-12-26', ['2026-12-25']))->toBe(2);
});
