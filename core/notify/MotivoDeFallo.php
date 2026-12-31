<?php

namespace Core\Notify;

enum MotivoDeFallo: string
{
    case CredencialRechazada = 'credencial_rechazada';
    case SinPermiso = 'sin_permiso';
    case CuentaInactiva = 'cuenta_inactiva';
    case RemitenteSinVerificar = 'remitente_sin_verificar';
    case LimiteAlcanzado = 'limite_alcanzado';
    case DestinoRechazado = 'destino_rechazado';
    case MensajeRechazado = 'mensaje_rechazado';
    case NoResponde = 'no_responde';
    case SinConfirmar = 'sin_confirmar';
    case SinConexion = 'sin_conexion';
    case Vencido = 'vencido';

    public function convieneReintentar(): bool
    {
        return in_array($this, [self::NoResponde, self::SinConfirmar], true);
    }

    public function campo(): string
    {
        return match ($this) {
            self::RemitenteSinVerificar => 'remitente',
            self::DestinoRechazado => 'correo_de_prueba',
            default => 'secreto',
        };
    }

    public function explicacion(): string
    {
        return match ($this) {
            self::CredencialRechazada => 'Elastic Email no reconoce estos datos. Cópialos de nuevo desde tu cuenta.',
            self::SinPermiso => 'La clave no tiene permiso para enviar. En Elastic Email, dale el permiso de envío.',
            self::CuentaInactiva => 'La cuenta de Elastic Email está inactiva o en revisión. Entra a tu cuenta y revisa sus avisos.',
            self::RemitenteSinVerificar => 'Este remitente no está autorizado. Verifica su dominio en Elastic Email.',
            self::LimiteAlcanzado => 'La cuenta de Elastic Email llegó a su límite de envíos. Revisa tu plan.',
            self::DestinoRechazado => 'No se puede enviar a este correo. En el plan gratuito, solo llega al correo de tu cuenta de Elastic Email.',
            self::MensajeRechazado => 'Elastic Email rechazó el mensaje.',
            self::NoResponde => 'Elastic Email no responde. Inténtalo en unos minutos.',
            self::SinConfirmar => 'Elastic Email no confirmó el envío. Revisa si llegó antes de intentarlo otra vez.',
            self::SinConexion => 'El correo estaba apagado.',
            self::Vencido => 'Pasó demasiado tiempo y el aviso ya no servía.',
        };
    }
}
