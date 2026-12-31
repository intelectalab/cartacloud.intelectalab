<?php

namespace Pos\Infrastructure\Sincronizacion;

enum TipoDeRevision: string
{
    case Rechazo = 'rechazo_sync';
    case CalculoDifiere = 'calculo_difiere';
    case RelojDesfasado = 'reloj_desfasado';
    case TarjetaDeRegalo = 'tarjeta_regalo_sin_red';
    case StockNegativo = 'stock_negativo';
    case SinPermiso = 'sin_permiso';
    case FueraDeTurno = 'fuera_de_turno';
    case NumeracionIrregular = 'numeracion_irregular';
    case ComprobanteRechazado = 'comprobante_rechazado';
}
