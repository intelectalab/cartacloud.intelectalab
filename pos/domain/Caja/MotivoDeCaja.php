<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

enum MotivoDeCaja: string
{
    case MontoInvalido = 'monto_invalido';
    case PagosNoCuadran = 'pagos_no_cuadran';
    case EfectivoInsuficiente = 'efectivo_insuficiente';
    case RecibidoSinEfectivo = 'recibido_sin_efectivo';
    case PropinaConCortesia = 'propina_con_cortesia';
    case CausaFaltante = 'causa_faltante';
    case FormaSinDeclarar = 'forma_sin_declarar';
    case FormaNoSeDeclara = 'forma_no_se_declara';
    case HoraInvalida = 'hora_invalida';
    case ZonaInvalida = 'zona_invalida';
    case PeriodoInvalido = 'periodo_invalido';
}
