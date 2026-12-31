<?php

namespace Pos\Infrastructure\Reportes;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Costeo\Costo;
use Pos\Infrastructure\Costeo\Calendario;
use stdClass;

final class ResumenesDeVenta
{
    private const int DIAS_POR_VEZ = 31;

    private const array VENTA = [
        'tabla' => 'resumen_venta_dia',
        'clave' => ['local_id', 'dia_operativo', 'canal'],
        'valores' => ['cuentas', 'venta_neta_cent', 'costo_cent', 'recargo_cent', 'propina_cent'],
    ];

    private const array PRODUCTO = [
        'tabla' => 'resumen_producto_dia',
        'clave' => ['local_id', 'dia_operativo', 'producto_id'],
        'valores' => ['unidades_mil', 'venta_neta_cent', 'costo_cent', 'cortesia_unidades_mil', 'cortesia_costo_cent'],
    ];

    private const string VENTAS = VentasDelPeriodo::FILAS.<<<'SQL'

        select local_id, dia::text as dia_operativo, canal, signo, sum(consumo_cent)::bigint as consumo_cent, sum(igv_cent)::bigint as igv_cent,
            sum(recargo_cent)::bigint as recargo_cent, sum(propina_cent)::bigint as propina_cent, sum(icbper_cent)::bigint as icbper_cent,
            sum(envio_cent)::bigint as envio_cent, sum(cuentas)::bigint as cuentas, sum(unidades_mil)::bigint as unidades_mil,
            sum(costo_mc)::bigint as costo_mc, sum(sin_costo_cent)::bigint as sin_costo_cent
        from fila group by local_id, dia, canal, signo
        SQL;

    private const string PRODUCTOS = PlatosVendidos::LINEAS.<<<'SQL'

        select local_id, dia::text as dia_operativo, producto_id, signo, sum(total_cent)::bigint as consumo_cent, sum(igv_cent)::bigint as igv_cent,
            sum(cantidad_mil)::bigint as unidades_mil, sum(costo_mc)::bigint as costo_mc, sum(sin_costo_cent)::bigint as sin_costo_cent,
            coalesce(sum(cantidad_mil) filter (where es_cortesia), 0)::bigint as cortesia_unidades_mil,
            coalesce(sum(costo_mc) filter (where es_cortesia), 0)::bigint as cortesia_costo_mc
        from linea where producto_id is not null group by local_id, dia, producto_id, signo
        SQL;

    public function desdeCuando(int $diasDeRepaso): string
    {
        $repaso = CarbonImmutable::parse(Calendario::hoy())->subDays($diasDeRepaso)->toDateString();
        $recienLlegada = DB::table('venta')->where('tenant_id', Tenancy::actual())
            ->whereRaw("recibida_en >= now() - interval '3 days'")->min('dia_operativo');

        return is_string($recienLlegada) ? min($repaso, $recienLlegada) : $repaso;
    }

    public function ultimoDiaCerrado(): string
    {
        return CarbonImmutable::parse(Calendario::diaOperativoDe(null))->subDay()->toDateString();
    }

    public function calcular(string $desde, string $hasta): int
    {
        $filas = 0;
        foreach (self::tramos($desde, $hasta) as $tramo) {
            $filas += DB::transaction(function () use ($tramo): int {
                DB::select("select pg_advisory_xact_lock(hashtextextended('resumenes:' || ?::text, 0))", [Tenancy::actual()]);

                return self::guardar(self::VENTA, self::ventas($tramo), $tramo) + self::guardar(self::PRODUCTO, self::productos($tramo), $tramo);
            });
        }

        return $filas;
    }

    /** @return list<string> */
    public function diferencias(string $desde, string $hasta): array
    {
        $diferencias = [];
        foreach (self::tramos($desde, $hasta) as $tramo) {
            foreach ([[self::VENTA, self::ventas($tramo)], [self::PRODUCTO, self::productos($tramo)]] as [$resumen, $actuales]) {
                $guardadas = self::guardadas($resumen, $tramo);
                foreach ($actuales->keys()->merge($guardadas->keys())->unique()->sort() as $clave) {
                    $esperada = $actuales->get($clave) ?? array_fill_keys($resumen['valores'], 0);
                    $guardada = $guardadas->get($clave) ?? array_fill_keys($resumen['valores'], 0);
                    foreach ($resumen['valores'] as $valor) {
                        if ($esperada[$valor] !== $guardada[$valor]) {
                            $diferencias[] = "{$resumen['tabla']} $clave $valor: resumen {$guardada[$valor]}, ventas {$esperada[$valor]}";
                        }
                    }
                }
            }
        }

        return $diferencias;
    }

    /** @return list<Periodo> */
    private static function tramos(string $desde, string $hasta): array
    {
        $tramos = [];
        for ($inicio = CarbonImmutable::parse($desde); $inicio->toDateString() <= $hasta; $inicio = $inicio->addDays(self::DIAS_POR_VEZ)) {
            $tramos[] = new Periodo(null, $inicio->toDateString(), min($hasta, $inicio->addDays(self::DIAS_POR_VEZ - 1)->toDateString()));
        }

        return $tramos;
    }

    /** @return Collection<string, array<string, int|string>> */
    private static function ventas(Periodo $tramo): Collection
    {
        return self::porClave(HechosDeVenta::consultar(self::VENTAS, $tramo), self::VENTA['clave'], function (Collection $filas): array {
            $totales = VentasDelPeriodo::totales($filas);

            return [
                'cuentas' => $totales->cuentas, 'venta_neta_cent' => $totales->ventaNetaCent, 'costo_cent' => Costo::enCentimos($totales->costoMc),
                'recargo_cent' => $totales->recargoCent, 'propina_cent' => $totales->propinaCent,
            ];
        });
    }

    /** @return Collection<string, array<string, int|string>> */
    private static function productos(Periodo $tramo): Collection
    {
        return self::porClave(HechosDeVenta::consultar(self::PRODUCTOS, $tramo), self::PRODUCTO['clave'], function (Collection $filas): array {
            $totales = VentasDelPeriodo::totales($filas);
            $neto = fn (string $columna): int => (int) $filas->sum(fn (stdClass $fila): int => $fila->signo * $fila->$columna);

            return [
                'unidades_mil' => $totales->unidadesMil, 'venta_neta_cent' => $totales->ventaNetaCent, 'costo_cent' => Costo::enCentimos($totales->costoMc),
                'cortesia_unidades_mil' => $neto('cortesia_unidades_mil'), 'cortesia_costo_cent' => Costo::enCentimos($neto('cortesia_costo_mc')),
            ];
        });
    }

    /**
     * @param  list<stdClass>  $filas
     * @param  list<string>  $clave
     * @param  callable(Collection<int, stdClass>): array<string, int>  $sumar
     * @return Collection<string, array<string, int|string>>
     */
    private static function porClave(array $filas, array $clave, callable $sumar): Collection
    {
        return collect($filas)->groupBy(fn (stdClass $fila): string => self::nombrar($fila, $clave))
            ->map(fn (Collection $grupo): array => [...array_intersect_key((array) $grupo->firstOrFail(), array_flip($clave)), ...$sumar($grupo)]);
    }

    /**
     * @param  array{tabla: string, clave: list<string>, valores: list<string>}  $resumen
     * @param  Collection<string, array<string, int|string>>  $filas
     */
    private static function guardar(array $resumen, Collection $filas, Periodo $tramo): int
    {
        $consulta = DB::table($resumen['tabla'])->where('tenant_id', Tenancy::actual())->whereBetween('dia_operativo', [$tramo->desde, $tramo->hasta]);
        $consulta->update(array_fill_keys($resumen['valores'], 0));
        foreach ($filas->values()->map(fn (array $fila): array => ['tenant_id' => Tenancy::actual(), ...$fila])->chunk(1000) as $grupo) {
            DB::table($resumen['tabla'])->upsert($grupo->all(), ['tenant_id', ...$resumen['clave']], $resumen['valores']);
        }

        return $filas->count();
    }

    /**
     * @param  array{tabla: string, clave: list<string>, valores: list<string>}  $resumen
     * @return Collection<string, array<string, int>>
     */
    private static function guardadas(array $resumen, Periodo $tramo): Collection
    {
        return DB::table($resumen['tabla'])->where('tenant_id', Tenancy::actual())->whereBetween('dia_operativo', [$tramo->desde, $tramo->hasta])
            ->get()->keyBy(fn (stdClass $fila): string => self::nombrar($fila, $resumen['clave']))
            ->map(fn (stdClass $fila): array => array_intersect_key((array) $fila, array_flip($resumen['valores'])));
    }

    /** @param  list<string>  $clave */
    private static function nombrar(stdClass $fila, array $clave): string
    {
        return implode(' ', array_map(fn (string $columna): string => (string) $fila->$columna, $clave));
    }
}
