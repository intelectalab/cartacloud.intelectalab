<?php

declare(strict_types=1);

namespace Pos\Domain\Comprobantes;

final readonly class ExplicacionDeEnvio
{
    private function __construct(public string $quePaso, public ?string $queHacer) {}

    public static function de(EstadoDelComprobante $estado, bool $vaEnResumen, bool $envioEncendido, ?string $detenido, int $fallos): self
    {
        return match (true) {
            $detenido !== null => self::detenido($detenido),
            $estado === EstadoDelComprobante::Emitido => self::pendiente($vaEnResumen, $envioEncendido, $fallos),
            $estado === EstadoDelComprobante::Enviado => new self('SUNAT lo recibió y todavía no responde.', null),
            $estado === EstadoDelComprobante::Aceptado => new self('SUNAT lo aceptó.', null),
            $estado === EstadoDelComprobante::Observado => new self(
                'SUNAT lo aceptó con una observación. El comprobante es válido.',
                'Lee la observación y corrige ese dato para los siguientes.',
            ),
            $estado === EstadoDelComprobante::Rechazado => new self(
                'SUNAT no lo aceptó: para SUNAT este comprobante no existe.',
                $vaEnResumen ? 'Corrige el dato que indica SUNAT y vuelve a enviarlo.' : 'Corrige el dato que indica SUNAT y emite uno nuevo desde la venta. Ese número no se vuelve a usar.',
            ),
            $estado === EstadoDelComprobante::Baja => new self('Está dado de baja en SUNAT.', null),
        };
    }

    private static function pendiente(bool $vaEnResumen, bool $envioEncendido, int $fallos): self
    {
        return match (true) {
            ! $envioEncendido => new self('Todavía no se envió a SUNAT: el envío está apagado.', 'Completa los datos de SUNAT en Configuración para encenderlo.'),
            $fallos > 0 => new self('El último intento no llegó a SUNAT. Se volverá a intentar solo.', null),
            $vaEnResumen => new self('Se enviará en el resumen de boletas de ese día.', null),
            default => new self('Está en la cola para enviarse a SUNAT.', null),
        };
    }

    private static function detenido(string $motivo): self
    {
        return match ($motivo) {
            'intentos' => new self('Se intentó muchas veces y SUNAT no respondió.', 'Cuando SUNAT vuelva a funcionar, envíalo otra vez.'),
            'sin_certeza' => new self(
                'Se envió más de una vez y no se sabe si SUNAT recibió el primero.',
                'Búscalo en SUNAT Operaciones en Línea con tu clave SOL antes de hacer otra cosa.',
            ),
            'original_no_vale' => new self('No se envía porque SUNAT rechazó el comprobante que corrige.', null),
            default => new self('No se envió porque uno de sus datos no es correcto.', 'Corrige el dato y vuelve a enviarlo.'),
        };
    }
}
