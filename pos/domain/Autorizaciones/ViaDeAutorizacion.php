<?php

declare(strict_types=1);

namespace Pos\Domain\Autorizaciones;

enum ViaDeAutorizacion: string
{
    case PinEnDispositivo = 'pin_en_dispositivo';
    case DispositivoPropio = 'dispositivo_propio';
}
