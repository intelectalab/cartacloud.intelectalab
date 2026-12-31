<?php

use Core\Auth\Interno\EquipoInterno;
use Illuminate\Support\Facades\DB;
use Tests\Interno\Equipo;

beforeEach(function () {
    Equipo::preparar();
    $hoy = now('America/Lima')->toDateString();
    $datos = [
        ['Rosa', 'nuevo', 'contacto', 'Local', '1', '2026-03-01 04:59:00+00', null],
        ['Marco', 'contactado', 'precios', 'Cadena', '2-4', '2026-03-01 05:00:00+00', $hoy],
        ['Lucía', 'demo', 'precios', 'Local', '1', '2026-03-10 12:00:00+00', '2099-01-05'],
        ['Jorge', 'cliente', 'chat', null, '5+', '2026-03-20 12:00:00+00', '2026-01-02'],
        ['Paty', 'perdido', 'chat', 'Cadena', null, '2026-03-25 12:00:00+00', null],
        ['=cmd()', 'cliente', '+HOY()', null, null, '2026-03-26 12:00:00+00', null],
    ];
    EquipoInterno::ejecutar(fn () => DB::table('prospecto')->insert(array_map(fn (array $uno): array => [
        'nombre' => $uno[0], 'telefono' => '+51987654321', 'consentimiento_contacto' => true, 'estado' => $uno[1], 'origen' => $uno[2], 'plan_interes' => $uno[3],
        'locales' => $uno[4], 'creado_en' => $uno[5], 'proximo_contacto' => $uno[6], 'motivo_perdida' => $uno[1] === 'perdido' ? 'precio' : null,
    ], $datos)));
});

it('filtra en el servidor', function (array $filtros, array $nombres) {
    $encontrados = Equipo::pide('GET', 'prospectos?'.http_build_query($filtros))->assertOk()->json('datos.*.nombre');
    expect($encontrados)->toEqualCanonicalizing($nombres);

    $tablero = Equipo::pide('GET', 'prospectos/tablero?'.http_build_query($filtros))->assertOk()->json('etapas');
    expect(array_merge(...array_column($tablero, 'datos')))->toHaveCount(count($nombres))->and(array_sum(array_column($tablero, 'total')))->toBe(count($nombres));

    $csv = Equipo::pide('POST', 'prospectos/descarga', $filtros)->assertOk()->getContent();
    expect(substr_count($csv, "\r\n"))->toBe(count($nombres) + 1);
})->with([
    'etapa' => [['estado' => 'demo'], ['Lucía']],
    'origen' => [['origen' => 'precios'], ['Marco', 'Lucía']],
    'plan' => [['plan' => 'Cadena'], ['Marco', 'Paty']],
    'locales' => [['locales' => '5+'], ['Jorge']],
    'llegada desde, en hora de Lima' => [['desde' => '2026-03-01'], ['Marco', 'Lucía', 'Jorge', 'Paty', '=cmd()']],
    'llegada hasta' => [['hasta' => '2026-02-28'], ['Rosa']],
    'llegada en un intervalo' => [['desde' => '2026-03-10', 'hasta' => '2026-03-20'], ['Lucía', 'Jorge']],
    'próximo contacto desde' => [['contacto_desde' => '2099-01-01'], ['Lucía']],
    'próximo contacto hasta' => [['contacto_hasta' => '2026-01-31'], ['Jorge']],
    'próximo contacto en un intervalo' => [['contacto_desde' => '2099-01-05', 'contacto_hasta' => '2099-01-05'], ['Lucía']],
    'le toca contacto' => [['por_contactar' => 'si'], ['Marco']],
    'varios con el buscador' => [['origen' => 'precios', 'plan' => 'Local', 'q' => 'luc'], ['Lucía']],
]);

it('rechaza filtros que no existen', function (string $filtro, string $campo) {
    foreach (['prospectos', 'prospectos/tablero'] as $uri) {
        Equipo::pide('GET', "$uri?$filtro")->assertUnprocessable()->assertJsonStructure(['campos' => [$campo]]);
    }
})->with([['estado=otro', 'estado'], ['locales=9', 'locales'], ['desde=ayer', 'desde'], ['desde=2026-02-02&hasta=2026-02-01', 'hasta'], ['contacto_desde=2026-02-02&contacto_hasta=2026-02-01', 'contacto_hasta']]);

it('resume con cifras reales y dice de dónde llegan', function () {
    $resumen = Equipo::pide('GET', 'prospectos/resumen')->assertOk()->json();
    expect($resumen['cifras'])->toBe(['total' => 6, 'sin_contactar' => 1, 'por_contactar' => 1, 'con_demo' => 1, 'cierre_bp' => 6667])
        ->and($resumen['origenes'][0])->toBe(['valor' => 'chat', 'cuantos' => 2])
        ->and($resumen['planes'])->toBe([['valor' => 'Cadena', 'cuantos' => 2], ['valor' => 'Local', 'cuantos' => 2]]);

    EquipoInterno::ejecutar(fn () => DB::table('prospecto')->update(['estado' => 'nuevo']));
    Equipo::pide('GET', 'prospectos/resumen')->assertJsonPath('cifras.cierre_bp', null);
});

it('descarga sin fórmulas y registra quién descargó', function () {
    $respuesta = Equipo::pide('POST', 'prospectos/descarga', ['estado' => 'cliente', 'q' => 'cmd'])->assertOk()->assertHeader('Content-Type', 'text/csv; charset=utf-8');
    expect($respuesta->getContent())->toStartWith("\xEF\xBB\xBF")->toContain("'=cmd()", "'+HOY()", ',+51987654321,', '"2026-03-26 07:00",Cliente');

    $registro = DB::table('nucleo.operador_accion')->where('accion', 'interesado.descargar')->sole();
    expect($registro->operador_id)->not->toBeNull()->and(json_decode($registro->detalle, true))->toBe(['filas' => 1, 'filtros' => ['estado' => 'cliente'], 'con_busqueda' => true]);
    $this->withToken('x')->postJson('v1/backoffice/prospectos/descarga')->assertUnauthorized();
});
