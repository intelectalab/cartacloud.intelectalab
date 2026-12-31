<?php

namespace Core\Auth\Acceso;

use Core\Api\Problema;

enum ErrorDeAcceso: string
{
    case CredencialesInvalidas = 'credenciales_invalidas';
    case FaltaSegundoFactor = 'falta_segundo_factor';
    case EnlaceVencido = 'enlace_vencido';
    case CorreoEnUso = 'correo_en_uso';
    case CodigoInvalido = 'codigo_invalido';
    case SegundoFactorActivo = 'segundo_factor_activo';
    case FaltaActivarSegundoFactor = 'falta_activar_segundo_factor';
    case AccesoPropio = 'acceso_propio';

    public function problema(): Problema
    {
        [$estado, $titulo, $detalle] = match ($this) {
            self::CredencialesInvalidas => [401, 'No pudimos ingresar', 'El correo, la contraseña o el código no coinciden. Revísalos e inténtalo de nuevo.'],
            self::FaltaSegundoFactor => [401, 'Falta tu código', 'Escribe el código de seis cifras de tu aplicación.'],
            self::EnlaceVencido => [422, 'Enlace vencido', 'Este enlace ya se usó o venció. Pide uno nuevo a quien administra tu empresa.'],
            self::CorreoEnUso => [409, 'Correo en uso', 'Ese correo ya tiene una cuenta. Usa otro.'],
            self::CodigoInvalido => [422, 'Código incorrecto', 'El código no coincide o ya se usó. Espera el siguiente e inténtalo de nuevo.'],
            self::SegundoFactorActivo => [409, 'Ya está activo', 'La verificación en dos pasos ya está activa. Desactívala para configurarla otra vez.'],
            self::FaltaActivarSegundoFactor => [403, 'Falta proteger tu cuenta', 'Activa tu código de seis cifras para usar el panel interno.'],
            self::AccesoPropio => [409, 'Es tu propio acceso', 'No puedes suspenderte. Pídeselo a otra persona del equipo.'],
        };

        return new Problema($this, $estado, $titulo, $detalle);
    }
}
