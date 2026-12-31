<?php

namespace Pos\Application\Carta;

enum AccionDeCarta: string
{
    case Crear = 'carta.crear';
    case Editar = 'carta.editar';
    case Archivar = 'carta.archivar';
    case Reactivar = 'carta.reactivar';
    case CambiarModificadores = 'carta.cambiar_modificadores';
    case CrearPrecio = 'precio.crear';
    case AnularPrecio = 'precio.anular';
    case MarcarAgotado = 'agotado.marcar';
    case RetirarAgotado = 'agotado.retirar';
}
