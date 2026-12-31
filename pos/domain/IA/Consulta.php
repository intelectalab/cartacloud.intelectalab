<?php

namespace Pos\Domain\IA;

final readonly class Consulta
{
    /** @param  list<DatoPersonal>  $personas */
    public function __construct(
        public string $funcion,
        #[\SensitiveParameter] public string $instrucciones,
        #[\SensitiveParameter] public string $texto,
        public EsquemaEstricto $esquema,
        #[\SensitiveParameter] public array $personas,
        public int $maximoDeSalida = 1000,
    ) {}
}
