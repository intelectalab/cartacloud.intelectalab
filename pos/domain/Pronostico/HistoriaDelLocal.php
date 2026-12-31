<?php

declare(strict_types=1);

namespace Pos\Domain\Pronostico;

use DateTimeImmutable;

final readonly class HistoriaDelLocal
{
    private const int DIAS_DE_LA_SEMANA = 7;

    /** @var array<string, list<VentaDeHora>> */
    private array $porDia;

    /**
     * @param  list<VentaDeHora>  $ventas
     * @param  list<string>  $feriados
     */
    public function __construct(
        array $ventas,
        public array $feriados,
        public ?string $primerDia,
        public string $desde,
        public string $hoy,
    ) {
        $porDia = [];
        foreach ($ventas as $venta) {
            $porDia[$venta->dia][] = $venta;
        }
        $this->porDia = $porDia;
    }

    public function diasMedidos(): int
    {
        return $this->primerDia === null || $this->primerDia >= $this->hoy ? 0 : (int) new DateTimeImmutable($this->primerDia)->diff(new DateTimeImmutable($this->hoy))->days;
    }

    /** @return list<VentaDeHora> */
    public function del(string $dia): array
    {
        return $this->porDia[$dia] ?? [];
    }

    public function ventaDel(string $dia): int
    {
        return array_sum(array_column($this->del($dia), 'ventaNetaCent'));
    }

    public function cuentasDel(string $dia): int
    {
        return array_sum(array_column($this->del($dia), 'cuentas'));
    }

    public function esFeriado(string $dia): bool
    {
        return in_array($dia, $this->feriados, true);
    }

    /** @return list<string> */
    public function mismosDias(string $dia, int $cuantos): array
    {
        $dias = [];
        $inicio = max($this->desde, $this->primerDia ?? $this->hoy);
        $fecha = new DateTimeImmutable($dia);
        while (count($dias) < $cuantos) {
            $fecha = $fecha->modify('-'.self::DIAS_DE_LA_SEMANA.' days');
            $texto = $fecha->format('Y-m-d');
            if ($texto < $inicio) {
                break;
            }
            if ($texto < $this->hoy && ! $this->esFeriado($texto)) {
                $dias[] = $texto;
            }
        }

        return $dias;
    }

    /** @return list<string> */
    public function feriadosVividos(): array
    {
        $inicio = max($this->desde, $this->primerDia ?? $this->hoy);

        return array_values(array_filter($this->feriados, fn (string $dia): bool => $dia >= $inicio && $dia < $this->hoy));
    }
}
