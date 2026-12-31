<?php

declare(strict_types=1);

namespace Pos\Domain\Pronostico;

use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Calculo\Redondeo;

final readonly class Pronostico
{
    public const int DIAS_NECESARIOS = 28;

    private const int SEMANAS = 8;

    private const int DIAS_COMPARABLES = 3;

    private const int FERIADOS_COMPARABLES = 2;

    public function __construct(private HistoriaDelLocal $historia) {}

    public function diasQueFaltan(): int
    {
        return max(0, self::DIAS_NECESARIOS - $this->historia->diasMedidos());
    }

    public function para(string $dia): ?VentaPrevista
    {
        $habitual = $this->diasQueFaltan() > 0 ? null : $this->habitual($dia);
        if ($habitual === null || ! $this->historia->esFeriado($dia)) {
            return $habitual;
        }
        $feriados = $this->comparacionDeFeriados();

        return $feriados === null
            ? new VentaPrevista($dia, $habitual->franjas, feriadoSinComparacion: true)
            : self::ajustar($habitual, ...$feriados);
    }

    private function habitual(string $dia): ?VentaPrevista
    {
        $parecidos = $this->historia->mismosDias($dia, self::SEMANAS);
        if (count($parecidos) < self::DIAS_COMPARABLES) {
            return null;
        }
        $abiertos = array_values(array_filter($parecidos, fn (string $otro): bool => $this->historia->cuentasDel($otro) > 0));
        if (count($abiertos) * 2 < count($parecidos)) {
            return new VentaPrevista($dia, []);
        }

        $sumas = [];
        $pesos = 0;
        foreach ($abiertos as $orden => $otro) {
            $peso = count($abiertos) - $orden;
            $pesos += $peso;
            foreach ($this->historia->del($otro) as $venta) {
                $antes = $sumas[$venta->hora] ?? [0, 0];
                $sumas[$venta->hora] = [
                    EnteroExacto::sumar($antes[0], EnteroExacto::multiplicar($venta->ventaNetaCent, $peso)),
                    $antes[1] + $venta->cuentas * $peso,
                ];
            }
        }
        $franjas = [];
        foreach ($sumas as $hora => [$venta, $cuentas]) {
            $franjas[] = new VentaDeHora($dia, $hora, Redondeo::dividir(max(0, $venta), $pesos), Redondeo::dividir(max(0, $cuentas), $pesos));
        }

        return new VentaPrevista($dia, array_values(array_filter($franjas, fn (VentaDeHora $franja): bool => $franja->ventaNetaCent > 0)));
    }

    /** @return array{int, int}|null */
    private function comparacionDeFeriados(): ?array
    {
        $vendido = 0;
        $esperado = 0;
        $comparados = 0;
        foreach ($this->historia->feriadosVividos() as $feriado) {
            $habitual = $this->habitual($feriado);
            if ($habitual !== null && $habitual->ventaNetaCent > 0) {
                $vendido += max(0, $this->historia->ventaDel($feriado));
                $esperado += $habitual->ventaNetaCent;
                $comparados++;
            }
        }

        return $comparados >= self::FERIADOS_COMPARABLES ? [$vendido, $esperado] : null;
    }

    private static function ajustar(VentaPrevista $habitual, int $vendido, int $esperado): VentaPrevista
    {
        $proporcion = fn (int $valor): int => Redondeo::dividir(EnteroExacto::multiplicar($valor, $vendido), $esperado);

        return new VentaPrevista($habitual->dia, array_map(fn (VentaDeHora $franja): VentaDeHora => new VentaDeHora(
            $franja->dia, $franja->hora, $proporcion($franja->ventaNetaCent), $proporcion($franja->cuentas),
        ), $habitual->franjas));
    }
}
