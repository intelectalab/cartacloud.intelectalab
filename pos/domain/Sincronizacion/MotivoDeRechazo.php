<?php

declare(strict_types=1);

namespace Pos\Domain\Sincronizacion;

enum MotivoDeRechazo: string
{
    case DispositivoRevocado = 'dispositivo_revocado';
    case SerieAjena = 'serie_ajena';
    case SerieCongelada = 'serie_congelada_reutilizada';
    case CorrelativoRepetido = 'correlativo_repetido';
    case DependenciaRechazada = 'dependencia_rechazada';
    case DependenciaSinLlegar = 'dependencia_sin_llegar';
    case DatosInvalidos = 'datos_invalidos';
    case EmpresaSoloLectura = 'empresa_solo_lectura';
    case TipoNoDisponible = 'tipo_no_disponible';
    case OperacionReutilizada = 'operacion_reutilizada';
    case YaRegistrado = 'ya_registrado';
    case PersonaNoValida = 'persona_no_valida';
    case TurnoNoEncontrado = 'turno_no_encontrado';
    case TurnoYaAbierto = 'turno_ya_abierto';
    case TurnoYaCerrado = 'turno_ya_cerrado';
    case VentaNoEncontrada = 'venta_no_encontrada';
    case VentaYaAnulada = 'venta_ya_anulada';
    case ComprobanteNoEncontrado = 'comprobante_no_encontrado';
    case NotaYaEmitida = 'nota_ya_emitida';
    case EquipoSinCaja = 'equipo_sin_caja';

    public function detalle(): string
    {
        return match ($this) {
            self::DispositivoRevocado => 'Este equipo ya no podía usar la caja cuando se hizo la operación. Avisa a tu administrador.',
            self::SerieAjena => 'La serie del comprobante no es de esta caja. Avisa a tu administrador.',
            self::SerieCongelada => 'La serie del comprobante ya no se podía usar en ese momento. Avisa a tu administrador.',
            self::CorrelativoRepetido => 'Ese número de comprobante ya existe. Avisa a tu administrador.',
            self::DependenciaRechazada => 'No se guardó porque depende de otra operación que fue rechazada. Revisa la primera.',
            self::DependenciaSinLlegar => 'Falta que llegue otra operación antes que esta. Se enviará de nuevo.',
            self::DatosInvalidos => 'Los datos llegaron incompletos o no son correctos. Avisa a soporte.',
            self::EmpresaSoloLectura => 'Tu suscripción solo permite consultar. Regularízala para volver a vender.',
            self::TipoNoDisponible => 'Esta operación todavía no está disponible. Actualiza la aplicación.',
            self::OperacionReutilizada => 'El identificador de esta operación ya se usó con otros datos. Avisa a soporte.',
            self::YaRegistrado => 'Este registro ya existe. Búscalo antes de crear otro.',
            self::PersonaNoValida => 'La persona que hizo la operación no existe en tu empresa. Avisa a tu administrador.',
            self::TurnoNoEncontrado => 'No encontramos el turno de esta operación en la caja. Avisa a tu administrador.',
            self::TurnoYaAbierto => 'La caja ya tiene un turno abierto. Ciérralo antes de abrir otro.',
            self::TurnoYaCerrado => 'Este turno ya se cerró. Actualiza la pantalla para ver el resultado.',
            self::VentaNoEncontrada => 'No encontramos la venta. Espera a que termine de subir o búscala otra vez.',
            self::VentaYaAnulada => 'Esta venta ya estaba anulada.',
            self::ComprobanteNoEncontrado => 'No encontramos el comprobante que se quiso corregir, o ya no es válido. Avisa a tu administrador.',
            self::NotaYaEmitida => 'Ese comprobante ya tenía una nota de crédito. Revisa cuál es la correcta.',
            self::EquipoSinCaja => 'Este equipo no es de caja. Haz esta operación desde la caja.',
        };
    }
}
