<?php

namespace Core\Api;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use LogicException;

final class Pagina
{
    private const string DATO_INVALIDO_EN_POSTGRES = '22';

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $consulta
     * @param  Closure(TModel): array<string, mixed>  $presentar
     */
    public static function de(Request $peticion, Builder $consulta, Orden $orden, Closure $presentar): JsonResponse
    {
        $limite = self::limite($peticion);
        $columnas = $orden->completo();
        $valores = self::leerCursor($peticion, $orden);

        $consulta = $consulta->clone()->reorder()->limit($limite + 1);
        foreach ($columnas as $columna => $direccion) {
            $consulta->orderBy($consulta->qualifyColumn($columna), $direccion);
        }
        if ($valores !== null) {
            self::continuarDespuesDe($consulta, $columnas, $valores);
        }

        $filas = self::consultar($consulta, $valores !== null);
        $pagina = $filas->take($limite);
        $posiciones = $pagina->map(fn (Model $fila): array => self::posicion($fila, $columnas));

        return new JsonResponse([
            'datos' => $pagina->map($presentar)->values()->all(),
            'siguiente_cursor' => $filas->count() > $limite ? self::escribirCursor($orden, $posiciones->last() ?? []) : null,
        ]);
    }

    private static function limite(Request $peticion): int
    {
        $maximo = config()->integer('api.limite_maximo');
        $pedido = $peticion->query('limite') ?? config()->integer('api.limite_predeterminado');
        $limite = filter_var($pedido, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $maximo]]);

        return $limite !== false ? $limite : throw Problema::de(
            CodigoDeError::DatosInvalidos,
            ['limite' => "Escribe un número entero entre 1 y $maximo."],
        );
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $consulta
     * @param  non-empty-array<string, 'asc'|'desc'>  $columnas
     * @param  non-empty-list<int|string|bool|float>  $valores
     */
    private static function continuarDespuesDe(Builder $consulta, array $columnas, array $valores): void
    {
        $columna = $consulta->qualifyColumn(array_key_first($columnas));
        $signo = array_shift($columnas) === 'asc' ? '>' : '<';
        $valor = array_shift($valores);
        if ($columnas === [] || $valores === []) {
            $consulta->where($columna, $signo, $valor);

            return;
        }

        $consulta->where($columna, "$signo=", $valor)->where(
            fn (Builder $resto) => $resto->where($columna, $signo, $valor)->orWhere(
                fn (Builder $empate) => self::continuarDespuesDe($empate, $columnas, $valores),
            ),
        );
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $consulta
     * @return Collection<int, TModel>
     */
    private static function consultar(Builder $consulta, bool $conCursor): Collection
    {
        try {
            return $consulta->get();
        } catch (QueryException $falla) {
            $cursorDanado = $conCursor && str_starts_with(TraductorDeErrores::estadoDePostgres($falla), self::DATO_INVALIDO_EN_POSTGRES);
            throw $cursorDanado ? Problema::de(CodigoDeError::CursorInvalido) : $falla;
        }
    }

    /**
     * @param  non-empty-array<string, 'asc'|'desc'>  $columnas
     * @return list<mixed>
     */
    private static function posicion(Model $fila, array $columnas): array
    {
        return array_map(
            fn (string $columna): mixed => $fila->getRawOriginal($columna)
                ?? throw new LogicException("La lista no puede ordenarse por $columna: tiene valores vacíos o no se consultó."),
            array_keys($columnas),
        );
    }

    /** @param  list<mixed>  $valores */
    private static function escribirCursor(Orden $orden, array $valores): string
    {
        $contenido = json_encode(
            ['lista' => $orden->lista, 'orden' => $orden->completo(), 'valores' => $valores],
            JSON_THROW_ON_ERROR,
        );

        return rtrim(strtr(base64_encode($contenido), '+/', '-_'), '=');
    }

    /** @return non-empty-list<int|string|bool|float>|null */
    private static function leerCursor(Request $peticion, Orden $orden): ?array
    {
        $cursor = $peticion->query('cursor');
        if ($cursor === null) {
            return null;
        }

        $contenido = is_string($cursor) ? json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true) : null;
        $valores = is_array($contenido) ? ($contenido['valores'] ?? null) : null;
        $corresponde = is_array($contenido)
            && ($contenido['lista'] ?? null) === $orden->lista
            && ($contenido['orden'] ?? null) === $orden->completo();
        if (! $corresponde || ! is_array($valores) || count($valores) !== count($orden->completo()) || ! array_all($valores, fn (mixed $valor): bool => is_scalar($valor))) {
            throw Problema::de(CodigoDeError::CursorInvalido);
        }

        return array_values($valores);
    }
}
