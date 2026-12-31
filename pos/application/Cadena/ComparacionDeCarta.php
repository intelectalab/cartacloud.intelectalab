<?php

namespace Pos\Application\Cadena;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Pos\Application\Carta\AdministrarCarta;
use Pos\Application\Carta\AdministrarPrecios;
use Pos\Application\Carta\Maestros;
use Pos\Infrastructure\Cadena\Adoptada;
use Pos\Infrastructure\Cadena\CartaPropia;
use Pos\Infrastructure\Cadena\CartaRecibida;
use Pos\Infrastructure\Carta\Categoria;
use Pos\Infrastructure\Carta\GrupoDeModificadores;
use Pos\Infrastructure\Carta\ListaDePrecio;
use Pos\Infrastructure\Carta\Modificador;
use Pos\Infrastructure\Carta\Producto;

final class ComparacionDeCarta
{
    private const string MOTIVO = 'Ya no está en la carta de la marca';

    /** @var array<string, array<int, int>> */
    private array $propios = ['categoria' => [], 'grupo' => [], 'opcion' => [], 'producto' => []];

    /** @var list<array{tipo: string, nombre: string, cambio: string, precio_cent: int|null}> */
    private array $cambios = [];

    private function __construct(private readonly int $matrizId, private readonly bool $aplicar)
    {
        foreach (Adoptada::query()->where('matriz_empresa_id', $matrizId)->get() as $una) {
            $this->propios[$una->tipo][$una->origen_id] = $una->propio_id;
        }
    }

    /** @return list<array{tipo: string, nombre: string, cambio: string, precio_cent: int|null}> */
    public static function ver(int $matrizId, CartaRecibida $carta): array
    {
        return new self($matrizId, false)->recorrer($carta);
    }

    /** @return list<array{tipo: string, nombre: string, cambio: string, precio_cent: int|null}> */
    public static function aplicar(int $matrizId, CartaRecibida $carta): array
    {
        return new self($matrizId, true)->recorrer($carta);
    }

    /** @return list<array{tipo: string, nombre: string, cambio: string, precio_cent: int|null}> */
    private function recorrer(CartaRecibida $carta): array
    {
        /** @var array{categorias: list<array<string, mixed>>, grupos: list<array<string, mixed>>, productos: list<array<string, mixed>>} $contenido */
        $contenido = $carta->contenido;
        $platos = array_values(array_filter(
            $contenido['productos'],
            fn (array $plato): bool => ($carta->excepciones[$plato['id']]['tipo'] ?? null) !== 'no_se_ofrece',
        ));
        foreach ($contenido['categorias'] as $categoria) {
            $this->igualar('categoria', Categoria::class, 'activa', $categoria['id'], ['nombre' => $categoria['nombre'], 'orden' => $categoria['orden']]);
        }
        $opciones = [];
        foreach ($contenido['grupos'] as $grupo) {
            $grupoId = $this->igualar('grupo', GrupoDeModificadores::class, 'activo', $grupo['id'], ['nombre' => $grupo['nombre'], 'minimo' => $grupo['minimo'], 'maximo' => $grupo['maximo']]);
            foreach ($grupo['opciones'] as $opcion) {
                $opciones[] = $opcion['id'];
                $this->igualar('opcion', Modificador::class, 'activo', $opcion['id'], ['grupo_id' => $grupoId, 'nombre' => $opcion['nombre'], 'precio_cent' => $opcion['precio_cent']]);
            }
        }
        usort($platos, fn (array $a, array $b): int => [$a['variante_de_id'] !== null, $a['id']] <=> [$b['variante_de_id'] !== null, $b['id']]);
        $ofrecidos = array_column($platos, 'id');
        $precios = CartaPropia::preciosGenerales(array_values($this->propios['producto']));
        $grupos = CartaPropia::gruposPorPlato(array_values($this->propios['producto']), array_values($this->propios['grupo']));
        foreach ($platos as $plato) {
            $this->igualarPlato($plato, $ofrecidos, $carta->excepciones[$plato['id']]['precio_cent'] ?? $plato['precio_cent'], $precios, $grupos);
        }
        $this->archivarLosQueNoEstan('producto', Producto::class, 'activo', $ofrecidos);
        $this->archivarLosQueNoEstan('opcion', Modificador::class, 'activo', $opciones);
        $this->archivarLosQueNoEstan('grupo', GrupoDeModificadores::class, 'activo', array_column($contenido['grupos'], 'id'));
        $this->archivarLosQueNoEstan('categoria', Categoria::class, 'activa', array_column($contenido['categorias'], 'id'));

        return $this->cambios;
    }

    /**
     * @param  array<string, mixed>  $plato
     * @param  list<int>  $ofrecidos
     * @param  array<int, int>  $precios
     * @param  array<int, list<int>>  $grupos
     */
    private function igualarPlato(array $plato, array $ofrecidos, ?int $precioCent, array $precios, array $grupos): void
    {
        $principal = in_array($plato['variante_de_id'], $ofrecidos, true) ? $plato['variante_de_id'] : null;
        $antes = count($this->cambios);
        $id = $this->igualar('producto', Producto::class, 'activo', $plato['id'], [
            ...array_intersect_key($plato, array_flip(CartaPropia::DATOS_DEL_PLATO)),
            'categoria_id' => $this->propios['categoria'][$plato['categoria_id']] ?? null,
            'variante_de_id' => $principal === null ? null : $this->propios['producto'][$principal] ?? null,
        ], $precioCent);
        $suyos = array_map(fn (int $grupo): ?int => $this->propios['grupo'][$grupo] ?? null, $plato['grupos']);
        $cambiaPrecio = $precioCent !== null && ($id === null || ($precios[$id] ?? null) !== $precioCent);
        $cambianGrupos = $suyos !== ($id === null ? [] : $grupos[$id] ?? []);
        if (($cambiaPrecio || $cambianGrupos) && count($this->cambios) === $antes) {
            $this->anotar('producto', $plato['nombre'], 'cambia', $precioCent);
        }
        if (! $this->aplicar || $id === null) {
            return;
        }
        if ($cambianGrupos) {
            AdministrarCarta::elegirGrupos($id, array_values(array_filter($suyos, is_int(...))));
        }
        if ($cambiaPrecio) {
            $lista = CartaPropia::listaGeneral() ?? Maestros::crear(new ListaDePrecio(['nombre' => 'General']));
            AdministrarPrecios::crear($lista->id, $id, $precioCent, null);
        }
    }

    /**
     * @param  class-string<Model>  $clase
     * @param  array<string, mixed>  $datos
     */
    private function igualar(string $tipo, string $clase, string $activo, int $origenId, array $datos, ?int $precioCent = null): ?int
    {
        $propioId = $this->propios[$tipo][$origenId] ?? null;
        $datos[$activo] = true;
        if ($propioId === null) {
            $this->anotar($tipo, (string) $datos['nombre'], 'nuevo', $precioCent);
            if (! $this->aplicar) {
                return null;
            }
            $propioId = (int) Maestros::crear(new $clase($datos))->getKey();
            Adoptada::query()->insert(['tenant_id' => Tenancy::actual(), 'matriz_empresa_id' => $this->matrizId, 'tipo' => $tipo, 'origen_id' => $origenId, 'propio_id' => $propioId]);

            return $this->propios[$tipo][$origenId] = $propioId;
        }
        if ($clase::query()->findOrFail($propioId)->fill($datos)->isDirty()) {
            $this->anotar($tipo, (string) $datos['nombre'], 'cambia', $precioCent);
            if ($this->aplicar) {
                Maestros::editar($clase, $propioId, $datos);
            }
        }

        return $propioId;
    }

    /**
     * @param  class-string<Model>  $clase
     * @param  array<int, mixed>  $siguen
     */
    private function archivarLosQueNoEstan(string $tipo, string $clase, string $activo, array $siguen): void
    {
        $sobran = array_diff_key($this->propios[$tipo], array_flip($siguen));
        foreach ($clase::query()->whereKey(array_values($sobran))->where($activo, true)->orderBy('id')->get() as $registro) {
            if ($this->loUsaLoPropio($tipo, (int) $registro->getKey())) {
                continue;
            }
            $this->anotar($tipo, (string) $registro->getAttribute('nombre'), 'se_archiva', null);
            if ($this->aplicar) {
                Maestros::archivar($clase, (int) $registro->getKey(), self::MOTIVO, $activo);
            }
        }
    }

    private function loUsaLoPropio(string $tipo, int $id): bool
    {
        $ajenos = Producto::query()->where('activo', true)->whereNotIn('id', array_values($this->propios['producto']));

        return match ($tipo) {
            'categoria' => $ajenos->where('categoria_id', $id)->exists(),
            'producto' => $ajenos->where('variante_de_id', $id)->exists(),
            'grupo' => array_any(
                CartaPropia::gruposPorPlato(array_values($ajenos->pluck('id')->all()), [$id]),
                fn (array $grupos): bool => $grupos !== [],
            ),
            default => false,
        };
    }

    private function anotar(string $tipo, string $nombre, string $cambio, ?int $precioCent): void
    {
        $this->cambios[] = ['tipo' => $tipo, 'nombre' => $nombre, 'cambio' => $cambio, 'precio_cent' => $precioCent];
    }
}
