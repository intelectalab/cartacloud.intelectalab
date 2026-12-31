<?php

namespace Core\Auth\Acceso;

enum AccionDeAcceso: string
{
    case Entrar = 'acceso.entrar';
    case Fallar = 'acceso.fallar';
    case Salir = 'acceso.salir';
    case CrearEnlace = 'acceso.crear_enlace';
    case CrearContrasena = 'acceso.crear_contrasena';
    case ActivarSegundoFactor = 'acceso.activar_segundo_factor';
    case QuitarSegundoFactor = 'acceso.quitar_segundo_factor';
}
