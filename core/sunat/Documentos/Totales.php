<?php

namespace Core\Sunat\Documentos;

final readonly class Totales
{
    public function __construct(
        public int $gravadoCent,
        public int $exoneradoCent,
        public int $inafectoCent,
        public int $igvCent,
        public int $icbperCent,
        public int $recargoCent,
        public int $importeCent,
    ) {}

    public function valorDeVentaCent(): int
    {
        return $this->gravadoCent + $this->exoneradoCent + $this->inafectoCent;
    }

    public function tributosCent(): int
    {
        return $this->igvCent + $this->icbperCent;
    }

    public function cuadran(): bool
    {
        return $this->valorDeVentaCent() + $this->tributosCent() + $this->recargoCent === $this->importeCent;
    }
}
