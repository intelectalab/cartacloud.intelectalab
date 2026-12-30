<?php

use Core\Api\Orden;
use Core\Api\Pagina;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\Aislamiento\EmpresaDePrueba;
use Tests\Aislamiento\Modelos\LocalDePrueba;

conDosEmpresas();

function listarLocales(string $uri, EmpresaDePrueba $empresa, Orden $orden): void
{
    enLaApi(fn () => Route::get($uri, fn (Request $peticion) => Pagina::de(
        $peticion,
        LocalDePrueba::query(),
        $orden,
        fn (LocalDePrueba $local) => ['id' => $local->id, 'nombre' => $local->nombre],
    ))->middleware(pedirComo($empresa)));
}

function crearLocales(EmpresaDePrueba $empresa, int $cuantos, string $creadoEn = '2026-12-30 10:00:00.123456+00', string $nombre = 'Local'): void
{
    Tenancy::ejecutarComo($empresa->id, function () use ($cuantos, $creadoEn, $nombre) {
        foreach (range(1, $cuantos) as $numero) {
            LocalDePrueba::create(['nombre' => "$nombre $numero", 'direccion' => 'Av. 1', 'creado_en' => $creadoEn]);
        }
    });
}

function recorrer(string $uri, int $limite): array
{
    $ids = [];
    $cursor = null;
    $paginas = 0;
    do {
        $pagina = test()->get("$uri?limite=$limite&cursor=$cursor")->assertOk();
        $ids = [...$ids, ...array_column($pagina->json('datos'), 'id')];
        $cursor = $pagina->json('siguiente_cursor');
    } while ($cursor !== null && ++$paginas < 100);

    return $ids;
}

it('entrega todas las filas aunque tengan la misma hora', function (array $columnas) {
    crearLocales($this->a, 25);
    listarLocales('locales', $this->a, new Orden('locales', $columnas));
    $esperado = Tenancy::ejecutarComo($this->a->id, function () use ($columnas) {
        $consulta = LocalDePrueba::query();
        foreach ($columnas as $columna => $direccion) {
            $consulta->orderBy($columna, $direccion);
        }

        return $consulta->orderBy('id', end($columnas))->pluck('id')->all();
    });

    expect(recorrer('v1/locales', 4))->toHaveCount(26)->toBe($esperado);
})->with([
    'fecha descendente' => [['creado_en' => 'desc']],
    'fecha ascendente' => [['creado_en' => 'asc']],
    'direcciones distintas' => [['creado_en' => 'desc', 'nombre' => 'asc']],
    'solo identificador' => [['id' => 'desc']],
]);

it('distingue horas que difieren en microsegundos', function () {
    foreach (['10:00:00.000001', '10:00:00.000002', '10:00:00.000003', '10:00:00.000004'] as $hora) {
        crearLocales($this->a, 1, "2026-01-01 $hora+00");
    }
    listarLocales('locales', $this->a, new Orden('locales', ['creado_en' => 'asc']));

    expect(array_unique(recorrer('v1/locales', 1)))->toHaveCount(5);
});

it('la última página y una lista vacía no tienen cursor', function () {
    enLaApi(fn () => Route::get('vacia', fn (Request $peticion) => Pagina::de(
        $peticion, LocalDePrueba::query()->where('nombre', 'Ninguno'), new Orden('vacia', ['id' => 'asc']), fn () => [],
    ))->middleware(pedirComo($this->a)));
    crearLocales($this->a, 1);
    listarLocales('locales', $this->a, new Orden('locales', ['id' => 'asc']));

    $this->get('v1/vacia')->assertExactJson(['datos' => [], 'siguiente_cursor' => null]);
    $this->get('v1/locales?limite=2')->assertJsonCount(2, 'datos')->assertJsonPath('siguiente_cursor', null);
    $this->get('v1/locales?limite=1')->assertJsonCount(1, 'datos')->assertJsonPath('siguiente_cursor', fn ($cursor) => is_string($cursor));
});

it('agregar una fila entre páginas no repite ninguna', function () {
    crearLocales($this->a, 4);
    listarLocales('locales', $this->a, new Orden('locales', ['creado_en' => 'desc']));
    $primera = $this->get('v1/locales?limite=3');
    crearLocales($this->a, 1, '2027-01-01 00:00:00+00');

    $segunda = $this->get('v1/locales?limite=3&cursor='.$primera->json('siguiente_cursor'))->assertOk();

    expect(array_intersect(array_column($primera->json('datos'), 'id'), array_column($segunda->json('datos'), 'id')))->toBe([])
        ->and($segunda->json('datos'))->toHaveCount(2);
});

it('acepta un límite de 1 a 200', function (string $limite) {
    listarLocales('locales', $this->a, new Orden('locales', ['id' => 'asc']));

    $this->get("v1/locales?limite=$limite")->assertOk();
})->with(['1', '200']);

it('rechaza otro límite', function (string $limite) {
    listarLocales('locales', $this->a, new Orden('locales', ['id' => 'asc']));

    $this->get("v1/locales?limite$limite")->assertUnprocessable()->assertJsonPath('codigo', 'datos_invalidos')
        ->assertJsonPath('campos.limite', 'Escribe un número entero entre 1 y 200.');
})->with(['=0', '=201', '=-1', '=abc', '=5.5', '[]=5']);

it('sin límite entrega 50', function () {
    crearLocales($this->a, 60);
    listarLocales('locales', $this->a, new Orden('locales', ['id' => 'asc']));

    $this->get('v1/locales')->assertJsonCount(50, 'datos');
});

it('rechaza un cursor dañado', function (Closure $danar) {
    crearLocales($this->a, 2);
    listarLocales('locales', $this->a, new Orden('locales', ['creado_en' => 'asc']));
    $cursor = $this->get('v1/locales?limite=1')->json('siguiente_cursor');

    $this->get('v1/locales?cursor'.$danar($cursor))->assertUnprocessable()->assertJsonPath('codigo', 'cursor_invalido');
})->with([
    'texto cualquiera' => [fn (string $cursor) => '=hola'],
    'cortado' => [fn (string $cursor) => '='.substr($cursor, 0, -6)],
    'lista en vez de texto' => [fn (string $cursor) => "[]=$cursor"],
    'fecha imposible' => [fn (string $cursor) => '='.cursorCon($cursor, ['2026-99-99', 1])],
    'faltan valores' => [fn (string $cursor) => '='.cursorCon($cursor, ['2026-12-30'])],
    'valor vacío' => [fn (string $cursor) => '='.cursorCon($cursor, [null, 1])],
    'valor que no es simple' => [fn (string $cursor) => '='.cursorCon($cursor, [['x'], 1])],
]);

function cursorCon(string $cursor, array $valores): string
{
    $partes = json_decode(base64_decode(strtr($cursor, '-_', '+/')), true);
    $partes['valores'] = $valores;

    return rtrim(strtr(base64_encode(json_encode($partes)), '+/', '-_'), '=');
}

it('rechaza un cursor de otra lista o de otro orden', function (string $lista, array $columnas) {
    crearLocales($this->a, 2);
    listarLocales('locales', $this->a, new Orden('locales', ['creado_en' => 'asc']));
    listarLocales('otra', $this->a, new Orden($lista, $columnas));
    $cursor = $this->get('v1/locales?limite=1')->json('siguiente_cursor');

    $this->get("v1/otra?cursor=$cursor")->assertUnprocessable()->assertJsonPath('codigo', 'cursor_invalido');
})->with([
    'otra lista' => ['otra', ['creado_en' => 'asc']],
    'otra columna' => ['locales', ['nombre' => 'asc']],
    'otra dirección' => ['locales', ['creado_en' => 'desc']],
]);

it('un cursor de una empresa usado por otra solo muestra lo propio', function () {
    crearLocales($this->a, 3);
    crearLocales($this->b, 3, nombre: 'De B');
    listarLocales('de-a', $this->a, new Orden('locales', ['creado_en' => 'asc']));
    listarLocales('de-b', $this->b, new Orden('locales', ['creado_en' => 'asc']));
    $cursor = $this->get('v1/de-a?limite=1')->json('siguiente_cursor');

    $nombres = array_column($this->get("v1/de-b?cursor=$cursor")->assertOk()->json('datos'), 'nombre');

    expect($nombres)->toContain('De B 1')->each->toMatch('/^(De B \d|Centro)$/');
});

it('no acepta ordenar por una columna con valores vacíos', function () {
    crearLocales($this->a, 2);
    listarLocales('locales', $this->a, new Orden('locales', ['ubigeo' => 'asc']));

    $this->get('v1/locales?limite=1')->assertInternalServerError();
});

it('reemplaza cualquier orden previo de la consulta', function () {
    crearLocales($this->a, 6);
    enLaApi(fn () => Route::get('locales', fn (Request $peticion) => Pagina::de(
        $peticion, LocalDePrueba::query()->orderByRaw('random()'), new Orden('locales', ['id' => 'asc']), fn (LocalDePrueba $local) => ['id' => $local->id],
    ))->middleware(pedirComo($this->a)));

    expect(recorrer('v1/locales', 2))->toHaveCount(7)->toBe(collect(recorrer('v1/locales', 3))->sort()->values()->all());
});
