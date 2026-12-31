<?php

namespace Pos\Application\Cadena;

use Core\Api\Problema;

enum ErrorDeCadena: string
{
    case ListaArchivada = 'lista_archivada';
    case ListaEnCurso = 'lista_en_curso';
    case ListaFirmada = 'lista_firmada';
    case FaltanObligatorios = 'faltan_obligatorios';
    case IncidenciaResuelta = 'incidencia_resuelta';
    case CodigoDeFranquiciaInvalido = 'codigo_de_franquicia_invalido';
    case YaTieneMarca = 'ya_tiene_marca';
    case SinMarca = 'sin_marca';
    case FranquiciaTerminada = 'franquicia_terminada';
    case NoComparteVentas = 'no_comparte_ventas';
    case MesSinTerminar = 'mes_sin_terminar';
    case RegaliaPreparada = 'regalia_preparada';
    case RegaliaFacturada = 'regalia_facturada';
    case VentasCambiaron = 'ventas_cambiaron';
    case CartaSinPlatos = 'carta_sin_platos';
    case SinCartaPublicada = 'sin_carta_publicada';
    case CartaCambio = 'carta_cambio';
    case ExcepcionRepetida = 'excepcion_repetida';
    case NoEsCocinaCentral = 'no_es_cocina_central';
    case PedidoAvanzado = 'pedido_avanzado';

    /** @param  array<string, mixed>  $adicionales */
    public function problema(array $adicionales = []): Problema
    {
        [$titulo, $detalle] = match ($this) {
            self::ListaArchivada => ['Lista archivada', 'Esta lista está archivada. Reactívala o usa otra.'],
            self::ListaEnCurso => ['Lista en curso', 'Ya hay una de estas listas sin firmar en este local. Termínala o anúlala antes de empezar otra.'],
            self::ListaFirmada => ['Lista cerrada', 'Esta lista ya se firmó o se anuló y no puede cambiar.'],
            self::FaltanObligatorios => ['Todavía no se puede firmar', 'Faltan puntos obligatorios o su foto. Complétalos y vuelve a firmar.'],
            self::IncidenciaResuelta => ['Incidencia resuelta', 'Esta incidencia ya se resolvió. Si volvió a pasar, reporta otra.'],
            self::CodigoDeFranquiciaInvalido => ['Código no válido', 'El código no existe, venció o es para otro RUC. Pide uno nuevo a la marca.'],
            self::YaTieneMarca => ['Ya perteneces a una marca', 'Termina esa relación antes de unirte a otra.'],
            self::SinMarca => ['Sin marca', 'Tu empresa no está unida a ninguna marca.'],
            self::FranquiciaTerminada => ['Franquicia terminada', 'La relación con esta empresa ya terminó. Invítala otra vez si vuelve.'],
            self::NoComparteVentas => ['No comparte sus ventas', 'Esta franquicia no autorizó que veas sus ventas. Pídele que lo active en su panel.'],
            self::MesSinTerminar => ['El mes no ha terminado', 'Prepara la regalía cuando el mes termine, con todas sus ventas.'],
            self::RegaliaPreparada => ['Regalía ya preparada', 'Ya preparaste la regalía de ese mes. Anúlala si necesitas calcularla otra vez.'],
            self::RegaliaFacturada => ['Regalía facturada', 'Esta regalía ya tiene su factura. Corrígela con una nota de crédito.'],
            self::VentasCambiaron => ['Las ventas cambiaron', 'Entraron ventas después de calcular. Revisa el nuevo importe y vuelve a confirmar.'],
            self::CartaSinPlatos => ['Tu carta no tiene platos', 'Agrega platos a tu carta antes de publicarla.'],
            self::SinCartaPublicada => ['Sin carta publicada', 'La marca todavía no publica su carta.'],
            self::CartaCambio => ['La carta cambió', 'La marca publicó cambios mientras revisabas. Míralos y vuelve a confirmar.'],
            self::ExcepcionRepetida => ['Ya tiene una excepción', 'Retira la excepción actual de ese plato antes de autorizar otra.'],
            self::NoEsCocinaCentral => ['No es una cocina central', 'Elige un local activo de tipo cocina central.'],
            self::PedidoAvanzado => ['El pedido ya avanzó', 'Este pedido ya pasó por ese paso. Actualiza la pantalla para ver cómo está.'],
        };

        return new Problema($this, 409, $titulo, $detalle, adicionales: $adicionales);
    }
}
