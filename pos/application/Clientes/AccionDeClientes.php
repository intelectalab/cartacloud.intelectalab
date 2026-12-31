<?php

namespace Pos\Application\Clientes;

enum AccionDeClientes: string
{
    case Crear = 'cliente.crear';
    case Editar = 'cliente.editar';
    case AgregarDireccion = 'cliente.agregar_direccion';
    case RetirarDireccion = 'cliente.retirar_direccion';
    case RegistrarConsentimiento = 'cliente.registrar_consentimiento';
    case Exportar = 'cliente.exportar';
    case Anonimizar = 'cliente.anonimizar';
    case EmitirTarjeta = 'tarjeta_regalo.emitir';
    case AnularTarjeta = 'tarjeta_regalo.anular';
}
