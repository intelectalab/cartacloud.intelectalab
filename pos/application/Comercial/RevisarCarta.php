<?php

namespace Pos\Application\Comercial;

use Illuminate\Support\Str;
use Pos\Infrastructure\Carta\Area;
use Pos\Infrastructure\Carta\Categoria;
use Pos\Infrastructure\Carta\GrupoDeModificadores;
use Pos\Infrastructure\Carta\Producto;
use Pos\Infrastructure\Hojas\HojaIlegible;
use Pos\Infrastructure\Hojas\LectorDeExcel;
use Pos\Infrastructure\Permisos\Local;

final class RevisarCarta
{
    private const array AFECTACIONES = ['gravado' => '10', 'exonerado' => '20', 'inafecto' => '30'];

    private const array TANDAS = ['entrada', 'fondo', 'postre', 'bebida'];

    private const int LARGO_DEL_NOMBRE = 120;

    private const int LARGO_DE_LA_DESCRIPCION = 500;

    private const int ELECCIONES = 50;

    private const int DECIMALES_DE_EXCEL = 8;

    /** @var list<array{hoja: string, fila: int|null, columna: string|null, mensaje: string}> */
    private array $errores = [];

    private string $hoja = '';

    private int $fila = 0;

    public static function leer(string $contenido): CartaLeida
    {
        return new self()->revisar($contenido);
    }

    public static function clave(string $texto): string
    {
        return Str::of($texto)->ascii()->lower()->squish()->value();
    }

    private function revisar(string $contenido): CartaLeida
    {
        try {
            $hojas = array_combine(array_map(self::clave(...), array_keys($leidas = LectorDeExcel::leer($contenido))), $leidas);
        } catch (HojaIlegible) {
            return $this->conUnError('No pudimos leer el archivo. Guárdalo como libro de Excel (.xlsx) y vuelve a subirlo.');
        }
        $platos = $this->tabla($hojas, PlantillaDeCarta::PLATOS, PlantillaDeCarta::COLUMNAS_DE_PLATOS);
        $opciones = $this->tabla($hojas, PlantillaDeCarta::OPCIONES, PlantillaDeCarta::COLUMNAS_DE_OPCIONES);
        if ($this->errores !== []) {
            return new CartaLeida([], [], [], $this->errores);
        }
        $maximo = config()->integer('comercial.filas_por_importacion');
        if (count($platos) + count($opciones) > $maximo) {
            return $this->conUnError("El archivo tiene más de $maximo filas. Divídelo y sube una parte cada vez.");
        }
        if ($platos === []) {
            return $this->conUnError('La hoja Platos está vacía. Escribe un plato en cada fila.');
        }

        $grupos = $this->grupos($opciones);
        [$leidos, $categoriasNuevas] = $this->platos($platos, $grupos);

        return new CartaLeida($leidos, array_values($grupos), $categoriasNuevas, $this->errores);
    }

    /**
     * @param  array<string, array<int, array<int, string>>>  $hojas
     * @param  list<string>  $columnas
     * @return array<int, array<string, string>>
     */
    private function tabla(array $hojas, string $nombre, array $columnas): array
    {
        $this->hoja = $nombre;
        $filas = $hojas[self::clave($nombre)] ?? null;
        if ($filas === null) {
            $this->anotar(null, "Falta la hoja $nombre. Descarga la plantilla y copia ahí tu carta.");

            return [];
        }
        $titulos = array_map(self::clave(...), $filas[1] ?? []);
        $lugares = [];
        foreach ($columnas as $columna) {
            $lugar = array_search(self::clave($columna), $titulos, true);
            if ($lugar === false) {
                $this->fila = 1;
                $this->anotar($columna, 'Falta esta columna. No cambies la primera fila de la plantilla.');
            } else {
                $lugares[$columna] = $lugar;
            }
        }
        unset($filas[1]);

        return array_filter(array_map(fn (array $fila): array => array_filter(
            array_map(fn (int $lugar): string => $fila[$lugar] ?? '', $lugares), fn (string $valor): bool => $valor !== '',
        ), $filas));
    }

    /**
     * @param  array<int, array<string, string>>  $filas
     * @return array<string, array{nombre: string, minimo: int, maximo: int, opciones: list<array{nombre: string, precio_cent: int}>}>
     */
    private function grupos(array $filas): array
    {
        $this->hoja = PlantillaDeCarta::OPCIONES;
        $existentes = array_flip(GrupoDeModificadores::query()->pluck('nombre')->map(self::clave(...))->all());
        $grupos = [];
        $primeras = [];
        foreach ($filas as $numero => $fila) {
            $this->fila = $numero;
            $nombre = $this->nombre($fila, 'Grupo');
            $opcion = $this->nombre($fila, 'Opción');
            $precio = isset($fila['Precio adicional']) ? $this->soles($fila['Precio adicional'], 'Precio adicional') : 0;
            if ($nombre === null) {
                continue;
            }
            $clave = self::clave($nombre);
            if (! isset($grupos[$clave])) {
                if (isset($existentes[$clave])) {
                    $this->anotar('Grupo', "\"$nombre\" ya existe en tu carta. Quita sus filas: puedes usarlo igual en la hoja Platos.");
                }
                $minimo = $this->entero($fila, 'Mínimo', 0);
                $maximo = $this->entero($fila, 'Máximo', 1);
                if ($maximo < max(1, $minimo)) {
                    $this->anotar('Máximo', 'El máximo debe ser 1 o más y no menor que el mínimo.');
                }
                $grupos[$clave] = ['nombre' => $nombre, 'minimo' => $minimo, 'maximo' => $maximo, 'opciones' => []];
                $primeras[$clave] = $numero;
            } elseif ((isset($fila['Mínimo']) && $this->entero($fila, 'Mínimo', 0) !== $grupos[$clave]['minimo'])
                || (isset($fila['Máximo']) && $this->entero($fila, 'Máximo', 1) !== $grupos[$clave]['maximo'])) {
                $this->anotar('Mínimo', "El grupo \"$nombre\" tiene otro mínimo o máximo en la fila {$primeras[$clave]}.");
            }
            if ($opcion !== null) {
                if (in_array(self::clave($opcion), array_map(self::clave(...), array_column($grupos[$clave]['opciones'], 'nombre')), true)) {
                    $this->anotar('Opción', "\"$opcion\" se repite en el grupo \"$nombre\".");
                }
                $grupos[$clave]['opciones'][] = ['nombre' => $opcion, 'precio_cent' => $precio ?? 0];
            }
        }
        foreach ($grupos as $clave => $grupo) {
            if (count($grupo['opciones']) < max(1, $grupo['minimo'])) {
                $this->fila = $primeras[$clave];
                $this->anotar('Opción', "El grupo \"{$grupo['nombre']}\" tiene menos opciones que su mínimo.");
            }
        }

        return $grupos;
    }

    /**
     * @param  array<int, array<string, string>>  $filas
     * @param  array<string, array{nombre: string, minimo: int, maximo: int, opciones: list<array{nombre: string, precio_cent: int}>}>  $grupos
     * @return array{list<array{fila: int, categoria: string, nombre: string, variante_de: string|null, descripcion: string|null, precio_cent: int, afectacion_igv: string, area_id: int|null, tanda: string|null, grupos: list<string>}>, list<string>}
     */
    private function platos(array $filas, array $grupos): array
    {
        $this->hoja = PlantillaDeCarta::PLATOS;
        $categorias = [];
        foreach (Categoria::query()->orderBy('activa')->get() as $categoria) {
            $categorias[self::clave($categoria->nombre)] = $categoria;
        }
        $areas = $this->areas();
        $gruposActivos = array_flip(GrupoDeModificadores::query()->where('activo', true)->pluck('nombre')->map(self::clave(...))->all());
        $enCarta = [];
        $principales = [];
        foreach (Producto::query()->get() as $producto) {
            $enCarta[$producto->categoria_id][self::clave($producto->nombre)] = true;
            if ($producto->activo && $producto->variante_de_id === null) {
                $principales[self::clave($producto->nombre)][] = 0;
            }
        }
        foreach ($filas as $fila) {
            if (isset($fila['Plato']) && ! isset($fila['Variante de'])) {
                $principales[self::clave($fila['Plato'])][] = 1;
            }
        }

        $platos = [];
        $vistos = [];
        $nuevas = [];
        foreach ($filas as $numero => $fila) {
            $this->fila = $numero;
            $categoria = $this->nombre($fila, 'Categoría');
            $nombre = $this->nombre($fila, 'Plato');
            $precio = isset($fila['Precio']) ? $this->soles($fila['Precio'], 'Precio') : $this->falta('Precio');
            $principal = $fila['Variante de'] ?? null;
            if ($principal !== null) {
                $cuantos = count($principales[self::clave($principal)] ?? []);
                if ($cuantos !== 1) {
                    $this->anotar('Variante de', $cuantos === 0
                        ? "No encontramos el plato principal \"$principal\". Escríbelo en otra fila, sin llenar Variante de."
                        : "Hay más de un plato llamado \"$principal\". Cambia el nombre de uno.");
                }
            }
            if (mb_strlen($fila['Descripción'] ?? '') > self::LARGO_DE_LA_DESCRIPCION) {
                $this->anotar('Descripción', 'Escribe '.self::LARGO_DE_LA_DESCRIPCION.' caracteres como máximo.');
            }
            $afectacion = self::AFECTACIONES[self::clave($fila['IGV'] ?? 'gravado')] ?? null;
            if ($afectacion === null) {
                $this->anotar('IGV', 'Escribe Gravado, Exonerado o Inafecto.');
            }
            $tanda = isset($fila['Tanda']) ? self::clave($fila['Tanda']) : null;
            if ($tanda !== null && ! in_array($tanda, self::TANDAS, true)) {
                $this->anotar('Tanda', 'Escribe Entrada, Fondo, Postre o Bebida.');
            }
            $suyos = [];
            foreach (array_filter(array_map(trim(...), explode(';', $fila['Opciones'] ?? '')), fn (string $grupo): bool => $grupo !== '') as $grupo) {
                if (! isset($grupos[self::clave($grupo)]) && ! isset($gruposActivos[self::clave($grupo)])) {
                    $this->anotar('Opciones', "No encontramos el grupo \"$grupo\". Agrégalo en la hoja Opciones.");
                }
                $suyos[self::clave($grupo)] = true;
            }
            $areaId = isset($fila['Área']) ? $this->area($fila['Área'], $areas) : null;
            if ($categoria === null || $nombre === null) {
                continue;
            }
            $claveDeCategoria = self::clave($categoria);
            $guardada = $categorias[$claveDeCategoria] ?? null;
            if ($guardada === null) {
                $nuevas[$claveDeCategoria] ??= $categoria;
            } elseif (! $guardada->activa) {
                $this->anotar('Categoría', "\"$categoria\" está archivada. Reactívala en Carta o usa otra.");
            } elseif (isset($enCarta[$guardada->id][self::clave($nombre)])) {
                $this->anotar('Plato', "\"$nombre\" ya existe en \"$categoria\". Quita esta fila y edítalo en Carta.");
            }
            $repetido = $vistos[$claveDeCategoria][self::clave($nombre)] ?? null;
            if ($repetido !== null) {
                $this->anotar('Plato', "\"$nombre\" ya está en la fila $repetido.");
            }
            $vistos[$claveDeCategoria][self::clave($nombre)] = $numero;
            $platos[] = [
                'fila' => $numero, 'categoria' => $categoria, 'nombre' => $nombre, 'variante_de' => $principal, 'descripcion' => $fila['Descripción'] ?? null,
                'precio_cent' => $precio ?? 0, 'afectacion_igv' => $afectacion ?? '10', 'area_id' => $areaId, 'tanda' => $tanda, 'grupos' => array_map(strval(...), array_keys($suyos)),
            ];
        }

        return [$platos, array_values($nuevas)];
    }

    /** @return array<string, list<int>> */
    private function areas(): array
    {
        $locales = Local::query()->pluck('nombre', 'id');
        $areas = [];
        foreach (Area::query()->where('activa', true)->get() as $area) {
            $areas[self::clave($area->nombre)][] = $area->id;
            $areas[self::clave($locales[$area->local_id].': '.$area->nombre)][] = $area->id;
        }

        return $areas;
    }

    /** @param  array<string, list<int>>  $areas */
    private function area(string $nombre, array $areas): ?int
    {
        $ids = $areas[self::clave($nombre)] ?? [];
        if (count($ids) !== 1) {
            $this->anotar('Área', $ids === []
                ? "No encontramos el área \"$nombre\". Créala en Configuración o deja la celda vacía."
                : "Hay más de un área \"$nombre\". Escribe Local: $nombre.");
        }

        return $ids[0] ?? null;
    }

    /** @param  array<string, string>  $fila */
    private function nombre(array $fila, string $columna): ?string
    {
        $valor = Str::squish($fila[$columna] ?? '');
        if ($valor === '') {
            return $this->falta($columna);
        }
        if (mb_strlen($valor) > self::LARGO_DEL_NOMBRE) {
            $this->anotar($columna, 'Escribe '.self::LARGO_DEL_NOMBRE.' caracteres como máximo.');
        }

        return $valor;
    }

    private function falta(string $columna): null
    {
        $this->anotar($columna, 'Falta este dato.');

        return null;
    }

    private function soles(string $escrito, string $columna): ?int
    {
        $limpio = str_replace(',', '.', (string) preg_replace('/^S\/\.?\s*|\s+/i', '', $escrito));
        $limpio = is_numeric($limpio) && abs((float) $limpio) < 1_000_000 ? number_format((float) $limpio, self::DECIMALES_DE_EXCEL, '.', '') : '';
        if (preg_match('/^(\d{1,6})\.(\d+)$/', $limpio, $partes) !== 1) {
            $this->anotar($columna, "\"$escrito\" no es un precio. Escribe un número en soles, como 25.50.");

            return null;
        }
        $decimales = rtrim($partes[2], '0');
        if (strlen($decimales) > 2) {
            $this->anotar($columna, 'Escribe el precio con dos decimales como máximo.');

            return null;
        }

        return (int) ($partes[1].str_pad($decimales, 2, '0'));
    }

    /** @param  array<string, string>  $fila */
    private function entero(array $fila, string $columna, int $siFalta): int
    {
        $valor = filter_var($fila[$columna] ?? $siFalta, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => self::ELECCIONES]]);
        if ($valor === false) {
            $this->anotar($columna, 'Escribe un número entero entre 0 y '.self::ELECCIONES.'.');
        }

        return $valor === false ? $siFalta : $valor;
    }

    private function anotar(?string $columna, string $mensaje): void
    {
        $this->errores[] = ['hoja' => $this->hoja, 'fila' => $columna === null ? null : $this->fila, 'columna' => $columna, 'mensaje' => $mensaje];
    }

    private function conUnError(string $mensaje): CartaLeida
    {
        return new CartaLeida([], [], [], [['hoja' => PlantillaDeCarta::PLATOS, 'fila' => null, 'columna' => null, 'mensaje' => $mensaje]]);
    }
}
