<?php

declare(strict_types=1);

namespace Pos\Domain\Comprobantes;

use DateInterval;
use DateTimeImmutable;

final readonly class PlazosDeSunat
{
    public function __construct(
        public int $diasParaEnviar,
        public int $diasParaDarDeBaja,
        public int $segundosDeEspera,
        public int $esperaMaxima,
        public int $intentosComoMaximo,
    ) {}

    public function limiteDeEnvio(string $fechaDeEmision): string
    {
        return self::sumar($fechaDeEmision, $this->diasParaEnviar);
    }

    public function limiteDeBaja(string $fechaDeEmision): string
    {
        return self::sumar($fechaDeEmision, $this->diasParaDarDeBaja);
    }

    public function seAgoto(int $intentos): bool
    {
        return $intentos >= $this->intentosComoMaximo;
    }

    public function esperaTras(int $intentos): int
    {
        $espera = $this->segundosDeEspera;
        for ($vuelta = 1; $vuelta < $intentos && $espera < $this->esperaMaxima; $vuelta++) {
            $espera *= 2;
        }

        return min($espera, $this->esperaMaxima);
    }

    private static function sumar(string $fecha, int $dias): string
    {
        return new DateTimeImmutable($fecha)->add(new DateInterval("P{$dias}D"))->format('Y-m-d');
    }
}
