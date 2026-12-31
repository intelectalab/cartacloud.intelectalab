<?php

use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Application\Comercial\AdministrarPromociones;
use Pos\Domain\Permisos\RolDeFabrica;
use Pos\Infrastructure\Comercial\MovimientoDePuntos;
use Tests\Acceso\Entrada;
use Tests\Comercial\Servidor\ComercialDePrueba as Comercial;

conDosEmpresas();

beforeEach(function () {
    $this->ana = Entrada::persona($this->a->id, 'Ana', RolDeFabrica::Dueno);
    $this->nombres = fn (string $ruta, string $campo = 'nombre'): array => collect(Comercial::pedir('GET', $ruta)->assertOk()->json('datos'))->pluck($campo)->sort()->values()->all();
    $this->guardar = fn (string $tabla, array $fila): int => Tenancy::ejecutarComo($this->a->id, fn () => DB::table($tabla)->insertGetId(['tenant_id' => $this->a->id, ...$fila]));
});

describe('promociones', function () {
    beforeEach(function () {
        $otro = ($this->guardar)('local', ['nombre' => 'Otro', 'direccion' => 'Calle 2', 'codigo_sunat' => '0009', 'hora_corte' => '04:00']);
        Tenancy::ejecutarComo($this->a->id, function () use ($otro) {
            PersonaActual::fijar($this->ana);
            $crear = fn (string $nombre, array $cambios) => AdministrarPromociones::crear(Comercial::promocion(['nombre' => $nombre, ...$cambios]))->id;
            $terminada = $crear('Terminada', ['locales' => [$otro]]);
            $vigente = $crear('Vigente', ['regla' => ['porcentaje_bp' => 500, 'canales' => ['salon']], 'locales' => [$this->a->localId]]);
            $programada = $crear('Programada', ['tipo' => 'monto', 'regla' => ['monto_cent' => 500, 'canales' => ['delivery', 'web']], 'requiere_cupon' => true]);
            $archivada = $crear('Archivada', []);
            foreach ([
                $terminada => ['desde' => '2020-06-01 05:00Z', 'hasta' => '2020-06-06 05:00Z'],
                $vigente => ['desde' => '2020-06-10 05:00Z', 'hasta' => '2095-01-01 05:00Z'],
                $programada => ['desde' => '2090-07-01 05:00Z'],
                $archivada => ['desde' => '2020-06-10 05:00Z', 'activa' => false],
            ] as $id => $cambios) {
                DB::table('promocion')->where('id', $id)->update($cambios);
            }
            PersonaActual::olvidar();
        });
        $this->otro = $otro;
    });

    it('filtra', function (string $filtro, array $esperadas) {
        expect(($this->nombres)('promociones?'.str_replace(['LOCAL', 'OTRO'], [$this->a->localId, $this->otro], $filtro)))->toBe($esperadas);
    })->with([
        'vigentes' => ['estado=vigente', ['Vigente']],
        'programadas' => ['estado=programada', ['Programada']],
        'terminadas' => ['estado=terminada', ['Terminada']],
        'archivadas' => ['estado=archivada', ['Archivada']],
        'varios estados' => ['estado=vigente,terminada', ['Terminada', 'Vigente']],
        'el último día cuenta' => ['desde=2020-06-05&hasta=2020-06-05', ['Terminada']],
        'el día siguiente al último no cuenta' => ['desde=2020-06-06&hasta=2020-06-09', []],
        'solo desde' => ['desde=2095-01-01', ['Archivada', 'Programada']],
        'solo hasta' => ['hasta=2020-06-09', ['Terminada']],
        'tipo' => ['tipo=monto', ['Programada']],
        'canal, con las que valen en todos' => ['canal=web', ['Archivada', 'Programada', 'Terminada']],
        'local, con las que valen en todos' => ['local_id=LOCAL', ['Archivada', 'Programada', 'Vigente']],
        'otro local' => ['local_id=OTRO', ['Archivada', 'Programada', 'Terminada']],
        'con cupón' => ['requiere_cupon=true', ['Programada']],
        'sin cupón' => ['requiere_cupon=false', ['Archivada', 'Terminada', 'Vigente']],
        'se combinan con el buscador' => ['q=ada&requiere_cupon=false&estado=terminada', ['Terminada']],
    ]);
});

it('filtra los cupones por estado y día de creación', function (string $filtro, array $esperados) {
    $promocion = Comercial::pedir('POST', 'promociones', Comercial::promocion(['requiere_cupon' => true]))->json('id');
    foreach ([['LIBRE', null, 3, true, '2026-05-02 04:59Z'], ['QUEDA', 2, 1, true, '2026-05-02 05:00Z'], ['LLENO', 1, 1, true, '2026-05-03 12:00Z'], ['VIEJO', 1, 1, false, '2026-05-04 12:00Z']] as [$codigo, $maximo, $usos, $activo, $creado]) {
        ($this->guardar)('cupon', ['promocion_id' => $promocion, 'codigo' => $codigo, 'usos_maximos' => $maximo, 'usos' => $usos, 'activo' => $activo, 'creado_en' => $creado]);
    }
    expect(($this->nombres)("promociones/$promocion/cupones?$filtro", 'codigo'))->toBe($esperados);
})->with([
    'disponibles' => ['estado=disponible', ['LIBRE', 'QUEDA']],
    'agotados' => ['estado=agotado', ['LLENO']],
    'archivados' => ['estado=archivado', ['VIEJO']],
    'el día es el de Lima' => ['desde=2026-05-01&hasta=2026-05-01', ['LIBRE']],
    'intervalo' => ['desde=2026-05-02&hasta=2026-05-03', ['LLENO', 'QUEDA']],
]);

it('filtra los combos', function () {
    $platos = Comercial::platos($this->a);
    $otra = ($this->guardar)('categoria', ['nombre' => 'Bebidas']);
    $combo = fn (string $nombre, int $categoria, ?int $area = null): int => Comercial::pedir('POST', 'combos', ['nombre' => $nombre, 'categoria_id' => $categoria, 'area_preparacion_id' => $area, 'componentes' => [['producto_id' => $platos['pollo'], 'cantidad' => 1]]])->assertCreated()->json('id');
    $area = ($this->guardar)('area_preparacion', ['local_id' => $this->a->localId, 'nombre' => 'Parrilla']);
    $uno = $combo('Uno', $platos['categoria'], $area);
    $dos = $combo('Dos', $otra);
    $tres = $combo('Tres', $platos['categoria']);
    $lista = ($this->guardar)('lista_precio', ['nombre' => 'Del local', 'local_id' => $this->a->localId]);
    ($this->guardar)('precio', ['lista_precio_id' => $lista, 'producto_id' => $uno, 'precio_cent' => 1000, 'vigente_desde' => now()->subDay()->toIso8601String()]);
    ($this->guardar)('precio', ['lista_precio_id' => $lista, 'producto_id' => $dos, 'precio_cent' => 1000, 'vigente_desde' => now()->addDay()->toIso8601String()]);
    ($this->guardar)('agotado', ['local_id' => $this->a->localId, 'producto_id' => $dos]);
    ($this->guardar)('agotado', ['local_id' => $this->a->localId, 'producto_id' => $uno, 'hasta' => now()->toIso8601String()]);
    Comercial::pedir('POST', "productos/$tres/baja", ['motivo' => 'x'])->assertNoContent();

    expect(($this->nombres)("combos?categoria_id=$otra"))->toBe(['Dos'])
        ->and(($this->nombres)("combos?categoria_id=$otra,{$platos['categoria']}"))->toBe(['Dos', 'Tres', 'Uno'])
        ->and(($this->nombres)("combos?area_preparacion_id=$area"))->toBe(['Uno'])
        ->and(($this->nombres)('combos?estado=archivado'))->toBe(['Tres'])
        ->and(($this->nombres)('combos?estado=activo'))->toBe(['Dos', 'Uno'])
        ->and(($this->nombres)('combos?estado=activo,archivado'))->toBe(['Dos', 'Tres', 'Uno'])
        ->and(($this->nombres)('combos?disponible=false'))->toBe(['Dos'])
        ->and(($this->nombres)("combos?disponible=true&local_id={$this->a->localId}"))->toBe(['Tres', 'Uno'])
        ->and(($this->nombres)("combos?disponible=false&local_id={$this->b->localId}"))->toBe([])
        ->and(($this->nombres)('combos?sin_precio=true'))->toBe(['Dos', 'Tres'])
        ->and(($this->nombres)('combos?sin_precio=false'))->toBe(['Uno']);
});

it('filtra las sugerencias por plato y estado', function () {
    $platos = Comercial::platos($this->a);
    $crear = fn (string $plato, string $otro) => Comercial::pedir('POST', 'reglas-maridaje', ['producto_id' => $platos[$plato], 'sugerir_producto_id' => $platos[$otro]])->assertCreated()->json('id');
    $crear('pollo', 'chicha');
    $archivada = $crear('gaseosa', 'papas');
    Comercial::pedir('POST', "reglas-maridaje/$archivada/baja", ['motivo' => 'x'])->assertNoContent();

    expect(($this->nombres)('reglas-maridaje?estado=activa', 'plato'))->toBe(['Pollo'])
        ->and(($this->nombres)('reglas-maridaje?estado=archivada', 'plato'))->toBe(['Gaseosa'])
        ->and(($this->nombres)("reglas-maridaje?producto_id={$platos['chicha']}", 'plato'))->toBe(['Pollo'])
        ->and(($this->nombres)("reglas-maridaje?producto_id={$platos['gaseosa']}&estado=activa", 'plato'))->toBe([]);
});

it('filtra los movimientos de puntos sin cambiar el saldo', function () {
    $cliente = Comercial::pedir('POST', 'clientes', ['nombre' => 'Rosa'])->json('id');
    Tenancy::ejecutarComo($this->a->id, function () use ($cliente) {
        foreach ([[10, '2026-05-02 04:59Z'], [20, '2026-05-02 05:00Z']] as [$puntos, $creado]) {
            MovimientoDePuntos::query()->create(['cliente_id' => $cliente, 'puntos' => $puntos, 'motivo' => 'ajuste', 'creado_en' => $creado]);
        }
    });
    Comercial::pedir('GET', "clientes/$cliente/puntos?desde=2026-05-02&hasta=2026-05-02")->assertOk()->assertJsonCount(1, 'movimientos')
        ->assertJsonPath('movimientos.0.puntos', 20)->assertJsonPath('saldo', 30);
});

it('rechaza un filtro que no existe', function (string $ruta, string $campo) {
    Comercial::pedir('GET', $ruta)->assertUnprocessable()->assertJsonValidationErrorFor($campo, 'campos');
})->with([
    ['promociones?estado=otra', 'estado'], ['promociones?estado[]=vigente', 'estado'], ['promociones?canal=otro', 'canal'], ['promociones?local_id=1x', 'local_id'],
    ['promociones?desde=ayer', 'desde'], ['promociones?desde=2026-05-02&hasta=2026-05-01', 'hasta'], ['promociones?requiere_cupon=quiza', 'requiere_cupon'],
    ['combos?categoria_id=abc', 'categoria_id'], ['combos?sin_precio=2', 'sin_precio'], ['reglas-maridaje?estado=otra', 'estado'],
]);
