<?php

namespace Core\Billing;

enum AccionDeSuscripcion: string
{
    case Abrir = 'suscripcion.abrir';
    case Cambiar = 'suscripcion.cambiar';
    case Exportar = 'suscripcion.exportar_empresa';
}
