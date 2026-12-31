<?php

namespace Pos\Infrastructure\IA;

enum MotivoDeFallo: string
{
    case ClaveRechazada = 'clave_rechazada';
    case SinSaldo = 'sin_saldo';
    case ModeloNoDisponible = 'modelo_no_disponible';
    case PeticionRechazada = 'peticion_rechazada';
    case DemasiadasPeticiones = 'demasiadas_peticiones';
    case NoDisponible = 'no_disponible';
    case SinConexion = 'sin_conexion';
    case Tiempo = 'tiempo';
    case Incompleta = 'incompleta';
    case Negativa = 'negativa';
    case RespuestaInvalida = 'respuesta_invalida';

    public function seReintenta(): bool
    {
        return in_array($this, [self::DemasiadasPeticiones, self::NoDisponible, self::SinConexion], true);
    }

    public function pudoCobrarse(): bool
    {
        return $this === self::Tiempo || $this === self::RespuestaInvalida;
    }
}
