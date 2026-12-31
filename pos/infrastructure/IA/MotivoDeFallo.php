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

    public function alProbarLaClave(): string
    {
        return match ($this) {
            self::ClaveRechazada => 'OpenAI no aceptó la clave. Revisa que esté completa, que siga activa y que tenga permiso de escritura en Responses.',
            self::SinSaldo => 'La cuenta de OpenAI no tiene saldo o llegó a su límite de gasto. Agrega saldo y vuelve a intentarlo.',
            self::ModeloNoDisponible => 'La cuenta de OpenAI no tiene acceso al modelo configurado. Habilítalo en el proyecto de OpenAI y vuelve a intentarlo.',
            self::PeticionRechazada => 'OpenAI rechazó la prueba. Revisa el modelo configurado con el equipo de desarrollo.',
            default => 'No se pudo comprobar la clave porque OpenAI no respondió. Revisa la conexión a internet y vuelve a intentarlo.',
        };
    }
}
