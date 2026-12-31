<?php

declare(strict_types=1);

namespace Pos\Domain\Comercial;

use Pos\Domain\Calculo\CalculoInvalido;
use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Calculo\MotivoDeRechazo;
use Pos\Domain\Calculo\Redondeo;

final readonly class MotorDePromociones
{
    private const int PUNTOS_BASICOS_POR_ENTERO = 10000;

    /**
     * @param  list<LineaPromocionable>  $lineas
     * @param  list<PromocionPorAplicar>  $promociones
     */
    public static function aplicar(string $canal, array $lineas, array $promociones): PromocionesAplicadas
    {
        if ($lineas === []) {
            throw new CalculoInvalido(MotivoDeRechazo::SinLineas);
        }
        $consumo = EnteroExacto::sumar(...array_map(fn (LineaPromocionable $linea): int => $linea->importeCent - $linea->descuentoManualCent, $lineas));
        $candidatas = array_filter($promociones, fn (PromocionPorAplicar $promocion): bool => $consumo >= ($promocion->regla->minimoCent ?? 0)
            && ($promocion->regla->canales === [] || in_array($canal, $promocion->regla->canales, true)));
        usort($candidatas, fn (PromocionPorAplicar $una, PromocionPorAplicar $otra): int => $una->id <=> $otra->id);
        $libres = array_filter($lineas, fn (LineaPromocionable $linea): bool => $linea->descuentoManualCent === 0);

        $porPromocion = [];
        $promocionPorLinea = array_fill(0, count($lineas), null);
        $descuentoPorLinea = array_fill(0, count($lineas), 0);
        while (($mejor = self::mejor($candidatas, $libres)) !== null) {
            [$promocion, $descuentos] = $mejor;
            $porPromocion[$promocion->id] = EnteroExacto::sumar(...array_values($descuentos));
            foreach ($descuentos as $posicion => $descuento) {
                $promocionPorLinea[$posicion] = $promocion->id;
                $descuentoPorLinea[$posicion] = $descuento;
            }
            $libres = array_diff_key($libres, $descuentos);
            $candidatas = array_filter($candidatas, fn (PromocionPorAplicar $otra): bool => $otra->id !== $promocion->id);
        }

        return new PromocionesAplicadas($porPromocion, array_values($promocionPorLinea), array_values($descuentoPorLinea));
    }

    /**
     * @param  array<int, PromocionPorAplicar>  $candidatas
     * @param  array<int, LineaPromocionable>  $libres
     * @return array{PromocionPorAplicar, array<int, int>}|null
     */
    private static function mejor(array $candidatas, array $libres): ?array
    {
        $mejor = null;
        $mayor = 0;
        foreach ($candidatas as $promocion) {
            $alcanzadas = array_filter($libres, fn (LineaPromocionable $linea): bool => $promocion->regla->alcanza($linea) && $promocion->rigeEn($linea->agregadaEn));
            $descuentos = self::descontar($promocion, $alcanzadas);
            $total = EnteroExacto::sumar(...array_values($descuentos));
            if ($total > $mayor) {
                $mejor = [$promocion, $descuentos];
                $mayor = $total;
            }
        }

        return $mejor;
    }

    /**
     * @param  array<int, LineaPromocionable>  $lineas
     * @return array<int, int>
     */
    private static function descontar(PromocionPorAplicar $promocion, array $lineas): array
    {
        $regla = $promocion->regla;
        $descuentos = match ($promocion->tipo) {
            TipoDePromocion::Porcentaje => array_map(fn (LineaPromocionable $linea): int => Redondeo::dividir(
                EnteroExacto::multiplicar($linea->importeCent, $regla->porcentajeBp ?? 0), self::PUNTOS_BASICOS_POR_ENTERO,
            ), $lineas),
            TipoDePromocion::Monto => self::repartir($regla->montoCent ?? 0, array_map(fn (LineaPromocionable $linea): int => $linea->importeCent, $lineas)),
            TipoDePromocion::LlevaPaga => self::regalar($regla->lleva ?? 1, $regla->paga ?? 1, self::enteras($lineas)),
            TipoDePromocion::PrecioFijo => array_map(fn (LineaPromocionable $linea): int => EnteroExacto::multiplicar(
                max(0, $linea->sinExtrasCent() - ($regla->precioCent ?? 0)), $linea->unidades(),
            ), self::enteras($lineas)),
        };

        return $regla->topeCent === null ? $descuentos : self::repartir($regla->topeCent, $descuentos);
    }

    /**
     * @param  array<int, int>  $pesos
     * @return array<int, int>
     */
    private static function repartir(int $montoCent, array $pesos): array
    {
        return RepartoDeMonto::segunPesos(min($montoCent, EnteroExacto::sumar(...array_values($pesos))), $pesos);
    }

    /**
     * @param  array<int, LineaPromocionable>  $lineas
     * @return array<int, int>
     */
    private static function regalar(int $lleva, int $paga, array $lineas): array
    {
        $unidades = EnteroExacto::sumar(...array_map(fn (LineaPromocionable $linea): int => $linea->unidades(), array_values($lineas)));
        $gratis = intdiv($unidades, $lleva) * ($lleva - $paga);
        $descuentos = array_map(fn (): int => 0, $lineas);
        uasort($lineas, fn (LineaPromocionable $una, LineaPromocionable $otra): int => $una->sinExtrasCent() <=> $otra->sinExtrasCent());
        foreach ($lineas as $posicion => $linea) {
            $suyas = min($gratis, $linea->unidades());
            $descuentos[$posicion] = EnteroExacto::multiplicar($linea->sinExtrasCent(), $suyas);
            $gratis -= $suyas;
        }

        return $descuentos;
    }

    /**
     * @param  array<int, LineaPromocionable>  $lineas
     * @return array<int, LineaPromocionable>
     */
    private static function enteras(array $lineas): array
    {
        return array_filter($lineas, fn (LineaPromocionable $linea): bool => $linea->unidades() > 0);
    }
}
