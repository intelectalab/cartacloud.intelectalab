<?php

declare(strict_types=1);

namespace Pos\Domain\Comercial;

use DateTimeImmutable;
use Pos\Domain\Calculo\CalculoInvalido;
use Pos\Domain\Calculo\MotivoDeRechazo;

final readonly class PromocionPorAplicar
{
    private const int PUNTOS_BASICOS_POR_ENTERO = 10000;

    public function __construct(
        public int $id,
        public TipoDePromocion $tipo,
        public string $desde,
        public ?string $hasta,
        public ReglaDePromocion $regla,
    ) {
        $valida = match ($tipo) {
            TipoDePromocion::Porcentaje => $regla->porcentajeBp > 0 && $regla->porcentajeBp <= self::PUNTOS_BASICOS_POR_ENTERO,
            TipoDePromocion::Monto => $regla->montoCent > 0,
            TipoDePromocion::LlevaPaga => $regla->paga > 0 && $regla->lleva > $regla->paga,
            TipoDePromocion::PrecioFijo => $regla->precioCent !== null && $regla->precioCent >= 0,
        };
        $topeValido = $regla->topeCent === null || $regla->topeCent > 0;
        if (! $valida || ! $topeValido || ($regla->horaDesde === null) !== ($regla->horaHasta === null)) {
            throw new CalculoInvalido(MotivoDeRechazo::PromocionInvalida);
        }
    }

    /** @param  array{id: int, tipo: string, desde: string, hasta: string|null, regla: array<string, mixed>}  $datos */
    public static function desde(array $datos): self
    {
        return new self($datos['id'], TipoDePromocion::from($datos['tipo']), $datos['desde'], $datos['hasta'], ReglaDePromocion::desde($datos['regla']));
    }

    public function rigeEn(string $momento): bool
    {
        if ($momento < $this->desde || ($this->hasta !== null && $momento >= $this->hasta)) {
            return false;
        }
        $hora = substr($momento, strpos($momento, 'T') + 1, strlen('00:00'));
        $dia = new DateTimeImmutable(strstr($momento, 'T', true) ?: $momento);
        if ($this->regla->horaDesde !== null && $this->regla->horaHasta !== null) {
            $pasaMedianoche = $this->regla->horaDesde >= $this->regla->horaHasta;
            $enHora = $pasaMedianoche
                ? $hora >= $this->regla->horaDesde || $hora < $this->regla->horaHasta
                : $hora >= $this->regla->horaDesde && $hora < $this->regla->horaHasta;
            if (! $enHora) {
                return false;
            }
            $dia = $pasaMedianoche && $hora < $this->regla->horaHasta ? $dia->modify('-1 day') : $dia;
        }

        return $this->regla->dias === [] || in_array((int) $dia->format('N'), $this->regla->dias, true);
    }
}
