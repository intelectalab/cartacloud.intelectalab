<?php

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Carta\GrupoDeProducto;
use Tests\Cadena\Servidor\Marca;

conDosEmpresas();

beforeEach(function () {
    Marca::duenos($this->a, $this->b);
    $this->fondos = Marca::pedir('POST', 'categorias', ['nombre' => 'Fondos'])->assertCreated()->json('id');
    $this->grupo = Marca::pedir('POST', 'modificador-grupos', ['nombre' => 'Término', 'minimo' => 1, 'maximo' => 1, 'modificadores' => [['nombre' => 'A punto', 'precio_cent' => 0]]])->assertCreated()->json('id');
    $this->lomo = platoDeLaMarca('Lomo saltado', 3500);
    $this->aji = platoDeLaMarca('Ají de gallina', 2800);
    Marca::pedir('POST', "productos/$this->lomo/modificador-grupos", ['grupos' => [$this->grupo]])->assertSuccessful();
    $this->franquicia = Marca::unir();
});

function platoDeLaMarca(string $nombre, int $precio): int
{
    $id = Marca::pedir('POST', 'productos', ['nombre' => $nombre, 'categoria_id' => test()->fondos])->assertCreated()->json('id');
    $lista = Tenancy::ejecutarComo(test()->a->id, fn () => DB::table('lista_precio')->whereNull('local_id')->whereNull('canal')->value('id'));
    Marca::pedir('POST', "listas-precio/$lista/precios", ['producto_id' => $id, 'precio_cent' => $precio])->assertCreated();

    return $id;
}

function cartaDeLaFranquicia(): array
{
    return Tenancy::ejecutarComo(test()->b->id, fn (): array => DB::table('producto')->where('activo', true)->orderBy('nombre')->get(['id', 'nombre'])->mapWithKeys(fn (object $plato): array => [
        $plato->nombre => DB::table('precio')->where('producto_id', $plato->id)->whereNull('anulado_en')->orderByDesc('vigente_desde')->value('precio_cent'),
    ])->all());
}

function adoptar(): int
{
    $numero = Marca::pedir('GET', 'mi-marca/carta', quien: 'Franco')->assertOk()->json('carta.numero');

    return Marca::pedir('POST', 'mi-marca/carta', ['numero' => $numero], 'Franco')->assertOk()->json('cambios');
}

it('la franquicia revisa y adopta la carta publicada', function () {
    Marca::pedir('GET', 'mi-marca/carta', quien: 'Franco')->assertExactJson(['carta' => null]);
    Marca::pedir('GET', 'carta-maestra')->assertJson(['hay_cambios' => true, 'publicada' => null]);
    Marca::pedir('POST', 'carta-maestra')->assertCreated()->assertJsonPath('numero', 1);
    Marca::pedir('GET', 'carta-maestra')->assertJson(['hay_cambios' => false, 'publicada' => ['numero' => 1, 'platos' => 2]]);

    $cambios = Marca::pedir('GET', 'mi-marca/carta', quien: 'Franco')->json('carta.cambios');
    expect(array_unique(array_column($cambios, 'cambio')))->toBe(['nuevo'])->and(cartaDeLaFranquicia())->toBe([]);
    expect(adoptar())->toBe(count($cambios));
    expect(cartaDeLaFranquicia())->toBe(['Ají de gallina' => 2800, 'Lomo saltado' => 3500]);
    Tenancy::ejecutarComo($this->b->id, fn () => expect(GrupoDeProducto::query()->where('activo', true)->count())->toBe(1));
    Marca::pedir('GET', 'mi-marca/carta', quien: 'Franco')->assertJsonPath('carta.cambios', []);
    Marca::pedir('GET', 'mi-marca', quien: 'Franco')->assertJsonPath('marca.carta_numero', 1);
});

it('los cambios de la marca llegan sin tocar los platos propios', function () {
    Marca::pedir('POST', 'carta-maestra');
    adoptar();
    $categoria = Marca::pedir('POST', 'categorias', ['nombre' => 'De la casa'], 'Franco')->json('id');
    Marca::pedir('POST', 'productos', ['nombre' => 'Causa', 'categoria_id' => $categoria], 'Franco')->assertCreated();
    Marca::pedir('POST', "productos/$this->aji/baja", ['motivo' => 'Sale de carta'])->assertNoContent();
    platoDeLaMarca('Arroz con pollo', 3000);
    Marca::pedir('POST', 'carta-maestra')->assertJsonPath('numero', 2);

    expect(array_column(Marca::pedir('GET', 'mi-marca/carta', quien: 'Franco')->json('carta.cambios'), 'cambio', 'nombre'))->toBe(['Arroz con pollo' => 'nuevo', 'Ají de gallina' => 'se_archiva']);
    adoptar();
    expect(cartaDeLaFranquicia())->toBe(['Arroz con pollo' => 3000, 'Causa' => null, 'Lomo saltado' => 3500]);
});

it('las excepciones autorizadas cambian el precio o quitan el plato', function () {
    Marca::pedir('POST', 'carta-maestra');
    $ruta = "franquicias/$this->franquicia/excepciones";
    Marca::pedir('POST', $ruta, ['producto_id' => $this->lomo, 'tipo' => 'precio'])->assertStatus(422);
    $id = Marca::pedir('POST', $ruta, ['producto_id' => $this->lomo, 'tipo' => 'precio', 'precio_cent' => 3900])->assertCreated()->json('id');
    Marca::pedir('POST', $ruta, ['producto_id' => $this->lomo, 'tipo' => 'no_se_ofrece'])->assertStatus(409)->assertJsonPath('codigo', 'excepcion_repetida');
    Marca::pedir('POST', $ruta, ['producto_id' => $this->aji, 'tipo' => 'no_se_ofrece'])->assertCreated();
    adoptar();
    expect(cartaDeLaFranquicia())->toBe(['Lomo saltado' => 3900]);

    Marca::pedir('POST', "excepciones-carta/$id/retiro", ['motivo' => 'Terminó'])->assertNoContent();
    Marca::pedir('GET', $ruta)->assertJsonCount(1, 'datos');
    $this->travel(1)->minutes();
    adoptar();
    expect(cartaDeLaFranquicia())->toBe(['Lomo saltado' => 3500]);
});

it('no adopta una carta que cambió mientras se revisaba', function () {
    Marca::pedir('POST', 'carta-maestra');
    Marca::pedir('POST', 'mi-marca/carta', ['numero' => 7], 'Franco')->assertStatus(409)->assertJsonPath('codigo', 'carta_cambio');
});
