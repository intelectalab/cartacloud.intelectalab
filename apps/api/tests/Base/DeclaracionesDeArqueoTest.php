<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Aislamiento\EmpresaDePrueba;
use Tests\Aislamiento\Fabrica;
use Tests\Caja\Servidor\TurnoDePrueba;

function turnoParaArquear(EmpresaDePrueba $empresa): TurnoDePrueba
{
    return TurnoDePrueba::abrir($empresa, DB::table('usuario')->insertGetId([
        'tenant_id' => $empresa->id, 'nombre' => 'Marisol', 'usuario_pos' => 'marisol',
    ]));
}

function declararArqueo(TurnoDePrueba $turno, int $numero, bool $autorizada = false): void
{
    $turno->crear('arqueo_declaracion', [
        'id' => (string) Str::uuid(), 'turno_id' => $turno->id, 'numero' => $numero, 'declarado_por' => $turno->cajeroId,
        'declarado_en' => '2026-12-31 04:00+00', 'autorizacion_id' => $autorizada ? $turno->autorizacion($turno->cajeroId) : null,
    ]);
    $turno->crear('arqueo_detalle', [
        'turno_id' => $turno->id, 'numero' => $numero, 'forma_pago' => 'efectivo',
        'declarado_cent' => 20000 - 1000 * $numero, 'esperado_cent' => 20000,
    ]);
}

beforeEach(function () {
    Tenancy::olvidar();
    $this->empresa = Fabrica::empresaCompleta('20111111111');
});
afterEach(fn () => Tenancy::olvidar());

it('conserva la primera declaración junto a la segunda autorizada', function () {
    $declaraciones = Tenancy::ejecutarComo($this->empresa->id, function () {
        $turno = turnoParaArquear($this->empresa);
        declararArqueo($turno, 1);
        declararArqueo($turno, 2, autorizada: true);

        return $turno->declaraciones();
    });

    expect($declaraciones)->toBe([[1, 19000, 20000], [2, 18000, 20000]]);
});

it('la base rechaza una segunda declaración sin autorización', function () {
    Tenancy::ejecutarComo($this->empresa->id, function () {
        $turno = turnoParaArquear($this->empresa);
        declararArqueo($turno, 1);

        expect(fn () => DB::transaction(fn () => declararArqueo($turno, 2)))
            ->toThrow(QueryException::class, 'ck_arqueo_segunda_autorizada');
    });
});

it('la aplicación no puede cambiar una declaración', function (string $tabla, string $columna) {
    Tenancy::ejecutarComo($this->empresa->id, function () use ($tabla, $columna) {
        expect(fn () => DB::transaction(fn () => DB::table($tabla)->update([$columna => 1])))
            ->toThrow(QueryException::class, 'permission denied');
    });
})->with([['arqueo_declaracion', 'numero'], ['arqueo_detalle', 'declarado_cent']]);
