<?php

namespace Pos\Application\Personal;

final readonly class RepartoCalculado
{
    public string $revision;

    /**
     * @param  list<ErrorDePersonal>  $impedimentos
     * @param  list<array{usuario_id: int, nombre: string, puesto: string|null, horas_mil: int, factor_bp: int, monto_cent: int}>  $lineas
     */
    public function __construct(public int $pozoCent, public array $impedimentos, public array $lineas)
    {
        $this->revision = hash('sha256', json_encode([$pozoCent, $lineas], JSON_THROW_ON_ERROR));
    }
}
