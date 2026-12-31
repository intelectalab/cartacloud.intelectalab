<?php

namespace Core\Auth\Interno;

enum AccionDelEquipo: string
{
    case Invitar = 'equipo.invitar';
    case Suspender = 'equipo.suspender';
    case Reactivar = 'equipo.reactivar';
    case Entrar = 'equipo.entrar';
    case Fallar = 'equipo.fallar';
    case ActivarSegundoFactor = 'equipo.activar_segundo_factor';
    case QuitarSegundoFactor = 'equipo.quitar_segundo_factor';
}
