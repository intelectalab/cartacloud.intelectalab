<?php

namespace Pos\Infrastructure\Suscripcion;

use Closure;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use stdClass;

final class DatosDeEmpresa
{
    public const string NO_SE_EXPORTA = '/hash|sal$|^sal_|token|secret|contrase|password|credencial|cifrad|certificad|llave|privad|huella|^clave|clave_|_clave|pin_|_pin$|^pin$|iteraciones/';

    private const array TABLAS_TECNICAS = ['operacion_en_linea', 'codigo_enlace', 'sincronizacion_log'];

    private const array SIN_SECRETO = ['comprobante' => ['hash'], 'rol' => ['pide_pin'], 'usuario' => ['pide_pin']];

    private const int FILAS_POR_LECTURA = 2000;

    private const string COLUMNAS = <<<'SQL'
        select c.relname::text as tabla, a.attname::text as columna, format_type(a.atttypid, null) as tipo
        from pg_class c
        join pg_attribute a on a.attrelid = c.oid and a.attnum > 0 and not a.attisdropped
        where c.relnamespace = 'public'::regnamespace and c.relkind in ('r', 'p') and not c.relispartition
            and (c.relname = 'empresa' or exists (select from pg_attribute t where t.attrelid = c.oid and t.attname = 'tenant_id' and not t.attisdropped))
        order by c.relname, a.attnum
        SQL;

    /** @return array<string, list<string>> */
    public static function columnas(): array
    {
        $tablas = [];
        foreach (DB::select(self::COLUMNAS) as $fila) {
            $permitida = in_array($fila->columna, self::SIN_SECRETO[$fila->tabla] ?? [], true) || preg_match(self::NO_SE_EXPORTA, $fila->columna) !== 1;
            if ($permitida && $fila->tipo !== 'bytea' && ! in_array($fila->tabla, self::TABLAS_TECNICAS, true)) {
                $tablas[$fila->tabla][] = $fila->columna;
            }
        }

        return $tablas;
    }

    /**
     * @param  list<string>  $columnas
     * @param  Closure(array<string, mixed>): void  $escribir
     */
    public static function leer(string $tabla, array $columnas, Closure $escribir): int
    {
        $gramatica = DB::getQueryGrammar();
        $empresa = $tabla === 'empresa' ? 'id' : 'tenant_id';
        DB::statement(sprintf(
            'declare exportacion no scroll cursor for select %s from %s where %s = %d',
            $gramatica->columnize($columnas), $gramatica->wrapTable($tabla), $empresa, Tenancy::actual(),
        ));
        $total = 0;
        do {
            $filas = DB::select('fetch forward '.self::FILAS_POR_LECTURA.' from exportacion');
            array_walk($filas, fn (stdClass $fila) => $escribir((array) $fila));
            $total += count($filas);
        } while ($filas !== []);
        DB::statement('close exportacion');

        return $total;
    }
}
