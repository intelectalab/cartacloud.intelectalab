<?php

namespace Pos\Application\Dispositivos;

use Core\Api\Problema;

enum ErrorDeDispositivos: string
{
    case CajaConEquipo = 'caja_con_equipo';
    case CajaSinEquipo = 'caja_sin_equipo';
    case CodigoVencido = 'codigo_vencido';
    case DispositivoRevocado = 'dispositivo_revocado';
    case PersonaNoValida = 'persona_no_valida';
    case TurnoAbierto = 'turno_abierto';
    case ColaPendiente = 'cola_pendiente';
    case SeriesAgotadas = 'series_agotadas';
    case EquipoYaRevocado = 'equipo_ya_revocado';

    public function problema(): Problema
    {
        [$estado, $titulo, $detalle] = match ($this) {
            self::CajaConEquipo => [409, 'La caja ya tiene un equipo', 'Entrega la caja desde ese equipo. Si se perdió o ya no funciona, revócalo en Configuración.'],
            self::CajaSinEquipo => [409, 'La caja no tiene equipo', 'No hay un equipo que revocar. Actualiza la pantalla.'],
            self::CodigoVencido => [410, 'El código ya no sirve', 'Venció, ya se usó o está mal escrito. Pide otro en Configuración, Equipos.'],
            self::DispositivoRevocado => [403, 'Este equipo ya no usa la caja', 'Pide a tu administrador un código nuevo para volver a registrarlo.'],
            self::PersonaNoValida => [403, 'Identifícate otra vez', 'La persona que opera el equipo no trabaja en este local. Vuelve a entrar con tu PIN.'],
            self::TurnoAbierto => [409, 'Hay un turno abierto', 'Cierra el turno de la caja antes de entregarla.'],
            self::ColaPendiente => [409, 'Faltan operaciones por subir', 'Espera a que el equipo termine de subir sus ventas y vuelve a entregar la caja.'],
            self::EquipoYaRevocado => [409, 'El equipo ya estaba retirado', 'Actualiza la pantalla.'],
            self::SeriesAgotadas => [409, 'No quedan series libres', 'Tu empresa ya usó todas las series disponibles. Comunícate con soporte.'],
        };

        return new Problema($this, $estado, $titulo, $detalle);
    }
}
