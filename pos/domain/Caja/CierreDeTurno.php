<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

final readonly class CierreDeTurno
{
    /** @param  list<CuentaPorCobrar>  $cuentasPorCobrar */
    public static function impedimentosPrevios(
        array $cuentasPorCobrar,
        int $colaPendiente,
        bool $hayRed,
    ): ImpedimentosPrevios {
        CajaInvalida::siEsNegativo($colaPendiente);

        $impedimentos = [];
        if ($cuentasPorCobrar !== []) {
            $impedimentos[] = ImpedimentoDeCierre::VentasPorCobrar;
        }
        if ($hayRed && $colaPendiente > 0) {
            $impedimentos[] = ImpedimentoDeCierre::ColaPendiente;
        }

        return new ImpedimentosPrevios($impedimentos, $cuentasPorCobrar, $colaPendiente);
    }

    public static function revisar(
        ImpedimentosPrevios $previos,
        Arqueo $arqueo,
        int $declaracionesPrevias,
        int $topeFaltanteCent,
        bool $autorizado,
        bool $hayRed,
    ): RevisionDeCierre {
        CajaInvalida::siEsNegativo($declaracionesPrevias, $topeFaltanteCent);

        if ($previos->impedimentos !== []) {
            return new RevisionDeCierre(EstadoDelTurno::Abierto, $previos->impedimentos, null);
        }
        if ($declaracionesPrevias > 0 && ! $autorizado) {
            return new RevisionDeCierre(
                EstadoDelTurno::Abierto,
                [ImpedimentoDeCierre::SegundaDeclaracionSinAutorizacion],
                null,
            );
        }
        if ($arqueo->faltanteCent() > $topeFaltanteCent && ! $autorizado) {
            return new RevisionDeCierre(
                EstadoDelTurno::Abierto,
                [ImpedimentoDeCierre::FaltanteSinAutorizacion],
                $arqueo,
            );
        }

        return new RevisionDeCierre($hayRed ? EstadoDelTurno::Cerrado : EstadoDelTurno::CerradoLocal, [], $arqueo);
    }
}
