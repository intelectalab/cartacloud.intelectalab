<?php

declare(strict_types=1);

namespace Pos\Domain\Permisos;

use InvalidArgumentException;

final readonly class Topes
{
    public const int DESCUENTO_MAXIMO_BP = 10_000;

    /** @var array<string, Capacidad> */
    public const array SIN_LIMITE = [
        'descuento_bp' => Capacidad::DescuentoSobreTope,
        'cortesia_cent' => Capacidad::CortesiaAplicar,
        'faltante_cent' => Capacidad::TurnoCerrarConFaltante,
    ];

    public function __construct(
        public int $descuentoBp = 0,
        public int $cortesiaCent = 0,
        public int $faltanteCent = 0,
    ) {
        if ($descuentoBp < 0 || $descuentoBp > self::DESCUENTO_MAXIMO_BP || $cortesiaCent < 0 || $faltanteCent < 0) {
            throw new InvalidArgumentException('Los topes no pueden ser negativos y el descuento no puede superar el 100 %.');
        }
    }

    /** @return array<string, int> */
    public function comoDatos(): array
    {
        return [
            'descuento_bp' => $this->descuentoBp,
            'cortesia_cent' => $this->cortesiaCent,
            'faltante_cent' => $this->faltanteCent,
        ];
    }

    public function elMasAlto(self $otro): self
    {
        return new self(
            max($this->descuentoBp, $otro->descuentoBp),
            max($this->cortesiaCent, $otro->cortesiaCent),
            max($this->faltanteCent, $otro->faltanteCent),
        );
    }
}
