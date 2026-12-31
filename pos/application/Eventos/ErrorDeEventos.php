<?php

namespace Pos\Application\Eventos;

use Core\Api\Problema;

enum ErrorDeEventos: string
{
    case NoEditable = 'cotizacion_no_editable';
    case CambioNoPermitido = 'cambio_de_estado_no_permitido';
    case SinContenido = 'cotizacion_sin_contenido';
    case Vencida = 'cotizacion_vencida';
    case EventoPasado = 'evento_pasado';
    case EventoPendiente = 'evento_pendiente';
    case SinConfirmar = 'cotizacion_sin_confirmar';
    case AdelantoExcedido = 'adelanto_excedido';
    case AmbienteOcupado = 'ambiente_ocupado';

    public function problema(): Problema
    {
        [$titulo, $detalle] = match ($this) {
            self::NoEditable => ['Ya no se puede cambiar', 'Solo se cambia lo cotizado mientras es un borrador. Regrésala a borrador para corregirla.'],
            self::CambioNoPermitido => ['Ese cambio no corresponde', 'La cotización ya cambió de estado. Actualiza la pantalla.'],
            self::SinContenido => ['La cotización está vacía', 'Agrega al menos un plato o un cargo con precio.'],
            self::Vencida => ['La fecha de vigencia ya pasó', 'Regrésala a borrador y elige una nueva fecha de vigencia.'],
            self::EventoPasado => ['La fecha del evento ya pasó', 'Cambia la fecha del evento antes de continuar.'],
            self::EventoPendiente => ['El evento todavía no ocurre', 'Podrás cerrarlo desde el día del evento.'],
            self::SinConfirmar => ['Falta confirmar el evento', 'Los adelantos se registran cuando el cliente confirma.'],
            self::AdelantoExcedido => ['El adelanto supera el saldo', 'Escribe un importe que no pase de lo que falta pagar.'],
            self::AmbienteOcupado => ['El ambiente está ocupado', 'Hay otra reserva en ese horario. Elige otro ambiente, fecha u hora.'],
        };

        return new Problema($this, 409, $titulo, $detalle);
    }
}
