<?php

namespace Pos\Domain\IA;

final readonly class PeticionAnonima
{
    private function __construct(
        public string $instrucciones,
        public string $texto,
        public EsquemaEstricto $esquema,
        public int $maximoDeSalida,
    ) {}

    public static function desde(#[\SensitiveParameter] Consulta $consulta, Anonimizador $anonimizador): self
    {
        return new self(
            $anonimizador->ocultar($consulta->instrucciones),
            $anonimizador->ocultar($consulta->texto),
            $consulta->esquema->ocultarCon($anonimizador),
            $consulta->maximoDeSalida,
        );
    }
}
