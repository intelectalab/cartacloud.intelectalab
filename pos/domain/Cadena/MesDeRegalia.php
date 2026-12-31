<?php

declare(strict_types=1);

namespace Pos\Domain\Cadena;

use DateTimeImmutable;

final readonly class MesDeRegalia
{
    private function __construct(
        public string $desde,
        public string $hasta,
    ) {}

    public static function de(string $mes, string $inicioDelContrato): ?self
    {
        $primero = new DateTimeImmutable("$mes-01");
        $hasta = $primero->format('Y-m-t');

        return $inicioDelContrato > $hasta ? null : new self(max($primero->format('Y-m-d'), $inicioDelContrato), $hasta);
    }

    public static function anteriorA(string $fecha): string
    {
        return new DateTimeImmutable($fecha)->modify('first day of last month')->format('Y-m');
    }

    public function termino(string $hoy): bool
    {
        return $this->hasta < $hoy;
    }
}
