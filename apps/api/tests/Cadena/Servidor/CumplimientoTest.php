<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Infrastructure\Costeo\Calendario;
use Tests\Costeo\Servidor\Api\CostosPorApi;
use Tests\Reportes\Cuenta;

conDosEmpresas();

beforeEach(function () {
    $this->surco = CostosPorApi::equipo($this->a);
    $crear = fn (string $nombre, string $momento): int => CostosPorApi::pedir('POST', 'listas-control', [
        'nombre' => $nombre, 'momento' => $momento, 'items' => [['texto' => 'Revisar', 'obligatorio' => false, 'exige_foto' => false, 'peso' => 1]],
    ])->assertCreated()->json('id');
    [$this->apertura, $this->auditoria, $this->cierre] = [$crear('Apertura', 'apertura'), $crear('Auditoría', 'auditoria'), $crear('Cierre', 'cierre')];
    enCadena(fn () => DB::table('checklist_plantilla')->update(['creada_en' => '2026-12-02 15:00+00']));
    foreach (['2026-12-01', '2026-12-10', '2026-12-10', '2026-12-11', '2026-12-12'] as $dia) {
        abrirCaja($this->a->localId, $dia);
    }
});

function enCadena(Closure $hacer): mixed
{
    return Tenancy::ejecutarComo(test()->a->id, $hacer);
}

function abrirCaja(int $localId, string $dia): void
{
    enCadena(function () use ($localId, $dia): void {
        $caja = DB::table('caja')->where('local_id', $localId)->value('id')
            ?? DB::table('caja')->insertGetId(['tenant_id' => test()->a->id, 'local_id' => $localId, 'nombre' => 'Caja']);
        Cuenta::guardar('turno_caja', [
            'id' => (string) Str::uuid(), 'local_id' => $localId, 'caja_id' => $caja, 'dispositivo_id' => Cuenta::dispositivo($localId), 'dia_operativo' => $dia,
            'abierto_por' => DB::table('usuario')->where('nombre', 'Ana')->value('id'), 'abierto_en' => "$dia 15:00+00", 'fondo_cent' => 0, 'estado' => 'cerrado',
            'cerrado_por' => DB::table('usuario')->where('nombre', 'Ana')->value('id'), 'cerrado_en' => "$dia 23:00+00",
        ]);
    });
}

function llenada(int $plantillaId, int $localId, string $cuando, bool $firmada = true): void
{
    enCadena(function () use ($plantillaId, $localId, $cuando, $firmada): void {
        $ana = DB::table('usuario')->where('nombre', 'Ana')->value('id');
        Cuenta::guardar('checklist_ejecucion', [
            'id' => (string) Str::uuid(), 'local_id' => $localId, 'plantilla_id' => $plantillaId, 'usuario_id' => $ana, 'iniciado_en' => $cuando,
            ...$firmada ? ['firmado_en' => $cuando, 'firmado_por' => $ana, 'puntaje_bp' => 10000] : [],
        ]);
    });
}

function cumplimiento(array $filtros = [], string $quien = 'Ana'): array
{
    return CostosPorApi::pedir('GET', 'reportes/listas-control', ['desde' => '2026-12-01', 'hasta' => '2026-12-31', ...$filtros], $quien)->assertOk()->json();
}

it('cuenta lo firmado contra los días que el local trabajó y dice qué falta', function () {
    llenada($this->apertura, $this->a->localId, '2026-12-10 14:00+00');
    llenada($this->apertura, $this->a->localId, '2026-12-10 16:00+00');
    llenada($this->apertura, $this->a->localId, '2026-12-11 14:00+00', firmada: false);
    llenada($this->cierre, $this->a->localId, '2026-12-12 06:00+00');
    llenada($this->auditoria, $this->a->localId, '2026-12-11 14:00+00');
    $visto = cumplimiento();

    expect(array_map(fn (array $una) => [$una['lista'], $una['esperadas'], $una['firmadas'], $una['faltan']], $visto['datos']))
        ->toBe([['Apertura', 3, 1, 2], ['Auditoría', null, 1, null], ['Cierre', 3, 1, 2]]);
    expect(array_map(fn (array $una) => [$una['dia'], $una['lista'], $una['local']], $visto['faltantes']))
        ->toBe([['2026-12-12', 'Apertura', 'Centro'], ['2026-12-12', 'Cierre', 'Centro'], ['2026-12-11', 'Apertura', 'Centro'], ['2026-12-10', 'Cierre', 'Centro']]);
    expect($visto['faltantes_en_total'])->toBe(4);
});

it('el cierre de hoy todavía no falta y una lista firmada sin abrir caja cuenta', function () {
    $hoy = enCadena(fn () => Calendario::diaOperativo($this->a->localId));
    abrirCaja($this->a->localId, $hoy);
    llenada($this->apertura, $this->surco, '2026-12-10 14:00+00');
    $deHoy = cumplimiento(['desde' => $hoy, 'hasta' => $hoy]);

    expect(array_column($deHoy['faltantes'], 'lista'))->toBe(['Apertura']);
    expect(array_column(cumplimiento(['local_id' => $this->surco])['datos'], 'firmadas', 'lista'))->toBe(['Apertura' => 1, 'Auditoría' => 0, 'Cierre' => 0]);
});

it('filtra el cumplimiento', function (Closure $filtros, array $listas, int $faltan) {
    $visto = cumplimiento($filtros->call($this));

    expect([array_column($visto['datos'], 'lista'), $visto['faltantes_en_total']])->toBe([$listas, $faltan]);
})->with([
    'tipo' => [fn () => ['momento' => 'cierre'], ['Cierre'], 3],
    'lista' => [fn () => ['plantilla_id' => $this->apertura], ['Apertura'], 3],
    'texto' => [fn () => ['q' => 'audi'], ['Auditoría'], 0],
    'local' => [fn () => ['local_id' => $this->surco], ['Apertura', 'Auditoría', 'Cierre'], 0],
    'fechas' => [fn () => ['desde' => '2026-12-11', 'hasta' => '2026-12-11'], ['Apertura', 'Auditoría', 'Cierre'], 2],
]);

it('cada quien ve el cumplimiento de sus locales y nadie el de otra empresa', function () {
    expect(cumplimiento(quien: 'Nora')['faltantes'])->toBe([]);
    CostosPorApi::pedir('GET', 'reportes/listas-control', ['local_id' => $this->a->localId], 'Nora')->assertForbidden();
    CostosPorApi::pedir('GET', 'reportes/listas-control', quien: 'Memo')->assertForbidden();
});

it('una lista archivada deja de esperarse', function () {
    CostosPorApi::pedir('POST', "listas-control/$this->cierre/baja", ['motivo' => 'Ya no se usa'])->assertNoContent();

    expect(array_column(cumplimiento()['datos'], 'lista'))->toBe(['Apertura', 'Auditoría']);
});
