<?php

declare(strict_types=1);

namespace Pos\Domain\Pronostico;

use Pos\Domain\Calculo\Redondeo;

final readonly class BuscadorDeAnomalias
{
    private const int SEMANAS = 8;

    private const int ANULACIONES_MINIMAS = 3;

    /** @param  array<string, int>  $anulaciones */
    public function __construct(private HistoriaDelLocal $historia, private array $anulaciones) {}

    /** @return list<Anomalia> */
    public function en(string $dia): array
    {
        if ($this->historia->esFeriado($dia)) {
            return [];
        }
        $parecidos = $this->historia->mismosDias($dia, self::SEMANAS);
        $abiertos = array_values(array_filter($parecidos, fn (string $otro): bool => $this->historia->cuentasDel($otro) > 0));
        if (count($abiertos) * 2 < count($parecidos)) {
            return [];
        }

        return array_values(array_filter([
            $this->comparar($dia, $abiertos, $this->historia->ventaDel(...), TipoDeAnomalia::VentaBaja, TipoDeAnomalia::VentaAlta),
            $this->historia->cuentasDel($dia) > 0
                ? $this->comparar($dia, $abiertos, $this->ticketDel(...), TipoDeAnomalia::TicketBajo, TipoDeAnomalia::TicketAlto)
                : null,
            $this->comparar($dia, $abiertos, fn (string $otro): int => $this->anulaciones[$otro] ?? 0, null, TipoDeAnomalia::AnulacionesAltas, self::ANULACIONES_MINIMAS),
        ]));
    }

    /**
     * @param  list<string>  $parecidos
     * @param  callable(string): int  $medir
     */
    private function comparar(string $dia, array $parecidos, callable $medir, ?TipoDeAnomalia $siEsBajo, TipoDeAnomalia $siEsAlto, int $margenMinimo = 1): ?Anomalia
    {
        $patron = PatronHabitual::de(array_map($medir, $parecidos), $margenMinimo);
        if ($patron === null) {
            return null;
        }
        $valor = $medir($dia);
        $tipo = match (true) {
            $patron->esAlto($valor) => $siEsAlto,
            $patron->esBajo($valor) => $siEsBajo,
            default => null,
        };

        return $tipo === null ? null : new Anomalia($tipo, $dia, $valor, $patron->habitual);
    }

    private function ticketDel(string $dia): int
    {
        return Redondeo::dividir(max(0, $this->historia->ventaDel($dia)), $this->historia->cuentasDel($dia));
    }
}
