<?php

namespace Pos\Application\Personal;

use Core\Api\Problema;

enum ErrorDePersonal: string
{
    case SinCosto = 'sin_costo_por_hora';
    case TurnoCruzado = 'turno_cruzado';
    case PeriodoAbierto = 'periodo_abierto';
    case TurnosAbiertos = 'turnos_abiertos';
    case YaLiquidado = 'periodo_ya_liquidado';
    case MarcasSinPareja = 'marcas_sin_pareja';
    case PozoVacio = 'pozo_vacio';
    case SinHoras = 'sin_horas';
    case RepartoCambio = 'reparto_cambio';

    public function problema(): Problema
    {
        [$titulo, $detalle] = match ($this) {
            self::SinCosto => ['Falta su costo por hora', 'Escribe cuánto cuesta su hora antes de programarle un turno.'],
            self::TurnoCruzado => ['Turno cruzado', 'Esta persona ya tiene un turno a esa hora. Cambia el horario o anula el otro.'],
            self::PeriodoAbierto => ['El periodo no terminó', 'Elige un periodo que termine antes de hoy, para no dejar dinero fuera.'],
            self::TurnosAbiertos => ['Hay cajas sin cerrar', 'Cierra los turnos de caja del periodo antes de repartir.'],
            self::YaLiquidado => ['Periodo ya repartido', 'Alguno de esos días ya se repartió. Elige días que no se hayan repartido.'],
            self::MarcasSinPareja => ['Hay marcas por corregir', 'Corrige las entradas o salidas que faltan: sin ellas, alguien recibiría de menos.'],
            self::PozoVacio => ['No hay dinero por repartir', 'En ese periodo no se recaudó nada. Elige otro.'],
            self::SinHoras => ['No hay horas para repartir', 'Nadie tiene horas trabajadas que cuenten en ese periodo. Revisa las marcas y los factores.'],
            self::RepartoCambio => ['El reparto cambió', 'Entraron ventas o marcas después de calcularlo. Calcúlalo otra vez y revísalo antes de cerrar.'],
        };

        return new Problema($this, 409, $titulo, $detalle);
    }
}
