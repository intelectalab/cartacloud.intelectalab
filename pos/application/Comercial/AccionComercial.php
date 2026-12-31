<?php

namespace Pos\Application\Comercial;

enum AccionComercial: string
{
    case CambiarCombo = 'combo.cambiar';
    case CrearCupones = 'cupon.crear';
    case ConfigurarPuntos = 'puntos.configurar';
    case AjustarPuntos = 'puntos.ajustar';
    case CambiarEfecto = 'modificador.cambiar_insumos';
    case ImportarCarta = 'carta.importar';
}
