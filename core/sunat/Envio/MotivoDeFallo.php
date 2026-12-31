<?php

namespace Core\Sunat\Envio;

enum MotivoDeFallo: string
{
    case SinConexion = 'sin_conexion';
    case Tiempo = 'tiempo';
    case NoDisponible = 'no_disponible';
    case Credenciales = 'credenciales';
    case YaRegistrado = 'ya_registrado';
    case ContenidoRechazado = 'contenido_rechazado';
    case TicketDesconocido = 'ticket_desconocido';
    case RespuestaInvalida = 'respuesta_invalida';

    private const array CODIGOS_DE_CREDENCIALES = [101, 102, 103, 104, 105, 106, 110, 111, 112, 113];

    private const int TICKET_INEXISTENTE = 127;

    private const int REGISTRADO_ANTES = 1033;

    public static function deCodigo(int $codigo): self
    {
        return match (true) {
            in_array($codigo, self::CODIGOS_DE_CREDENCIALES, true) => self::Credenciales,
            $codigo === self::TICKET_INEXISTENTE => self::TicketDesconocido,
            $codigo === self::REGISTRADO_ANTES => self::YaRegistrado,
            $codigo >= 1000 && $codigo < 4000 => self::ContenidoRechazado,
            default => self::NoDisponible,
        };
    }

    public function seReintenta(): bool
    {
        return ! in_array($this, [self::Credenciales, self::ContenidoRechazado], true);
    }

    public function explicacion(): string
    {
        return match ($this) {
            self::SinConexion => 'No hubo conexión con SUNAT. Se volverá a intentar.',
            self::Tiempo => 'SUNAT demoró demasiado en responder. Se volverá a intentar.',
            self::NoDisponible => 'El servicio de SUNAT no está disponible. Se volverá a intentar.',
            self::Credenciales => 'SUNAT no aceptó el usuario o la clave SOL. Revísalos en Configuración.',
            self::YaRegistrado => 'SUNAT ya tenía este comprobante. Se está buscando su constancia.',
            self::ContenidoRechazado => 'SUNAT no recibió el documento porque encontró un error en sus datos.',
            self::TicketDesconocido => 'SUNAT no encuentra el envío anterior. Se volverá a enviar.',
            self::RespuestaInvalida => 'SUNAT respondió algo que no se pudo leer. Se volverá a intentar.',
        };
    }
}
