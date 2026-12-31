<?php

namespace Tests\Comercial\Dominio;

use Pos\Domain\Calculo\CalculoInvalido;
use Pos\Domain\Comercial\CanjeDePuntos;
use Pos\Domain\Comercial\ComponenteElegido;
use Pos\Domain\Comercial\LineaPromocionable;
use Pos\Domain\Comercial\MotorDePromociones;
use Pos\Domain\Comercial\PrecioDeCombo;
use Pos\Domain\Comercial\PromocionPorAplicar;
use Pos\Domain\Comercial\Puntos;
use Pos\Domain\Comercial\RepartoDeCombo;
use Pos\Domain\Comercial\TratamientoDelCanje;

final class AdaptadorComercial
{
    public const array OPERACIONES = ['combo', 'despliegue_de_combo', 'promociones', 'puntos', 'canje'];

    public static function resolver(array $caso): array
    {
        $entrada = $caso['entrada'];
        try {
            return ['esperado' => match ($caso['operacion']) {
                'combo' => self::combo($entrada),
                'despliegue_de_combo' => ['componentes' => RepartoDeCombo::enAreas($entrada['cantidad_mil'], $entrada['area_preparacion_id'], $entrada['componentes'])],
                'promociones' => self::promociones($entrada),
                'puntos' => ['puntos' => Puntos::porConsumo($entrada['consumo_cent'], $entrada['cent_por_punto'])],
                'canje' => self::canje($entrada),
            }];
        } catch (CalculoInvalido $error) {
            return ['rechazo' => $error->motivo->value];
        }
    }

    private static function combo(array $entrada): array
    {
        $precio = PrecioDeCombo::calcular($entrada['precio_cent'], $entrada['opciones_cent'], array_map(
            fn (array $componente) => new ComponenteElegido($componente['cantidad_mil'], $componente['recargo_cent'], $componente['opciones_cent']),
            $entrada['componentes'],
        ));

        return ['precio_unit_cent' => $precio->precioUnitCent, 'extras_cent' => $precio->extrasCent];
    }

    private static function promociones(array $entrada): array
    {
        $resultado = MotorDePromociones::aplicar(
            $entrada['canal'],
            array_map(fn (array $linea) => new LineaPromocionable(...array_values($linea)), $entrada['lineas']),
            array_map(PromocionPorAplicar::desde(...), $entrada['promociones']),
        );

        return [
            'promociones' => array_map(fn (int $id, int $descuento) => ['promocion_id' => $id, 'descuento_cent' => $descuento], array_keys($resultado->porPromocion), $resultado->porPromocion),
            'lineas' => array_map(fn (?int $id, int $descuento) => ['promocion_id' => $id, 'descuento_cent' => $descuento], $resultado->promocionPorLinea, $resultado->descuentoPorLinea),
        ];
    }

    private static function canje(array $entrada): array
    {
        $canje = CanjeDePuntos::calcular($entrada['puntos'], $entrada['valor_punto_cent'], $entrada['lineas_cent'], TratamientoDelCanje::from($entrada['tratamiento']));

        return ['puntos_usados' => $canje->puntosUsados, 'monto_cent' => $canje->montoCent, 'lineas' => $canje->descuentoPorLinea, 'por_pagar_cent' => $canje->porPagarCent];
    }
}
