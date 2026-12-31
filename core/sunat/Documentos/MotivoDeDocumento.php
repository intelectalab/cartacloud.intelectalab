<?php

namespace Core\Sunat\Documentos;

enum MotivoDeDocumento: string
{
    case SinLineas = 'sin_lineas';
    case TotalesDistintos = 'totales_distintos';
    case LineaSinImporte = 'linea_sin_importe';
    case BolsasSinCantidad = 'bolsas_sin_cantidad';
    case FaltaCliente = 'falta_cliente';
    case RucInvalido = 'ruc_invalido';
    case AfectacionDesconocida = 'afectacion_desconocida';
    case TasasMezcladas = 'tasas_mezcladas';
    case NumeracionInvalida = 'numeracion_invalida';
    case DatosDelEmisor = 'datos_del_emisor';
    case FormatoNoValido = 'formato_no_valido';

    public function explicacion(): string
    {
        return match ($this) {
            self::SinLineas => 'El comprobante no tiene ningún producto.',
            self::TotalesDistintos => 'La suma de los productos no coincide con el total del comprobante.',
            self::LineaSinImporte => 'Un producto quedó con importe cero y SUNAT lo exige declarar de otra manera.',
            self::BolsasSinCantidad => 'Hay impuesto por bolsas, pero no se sabe cuántas bolsas fueron.',
            self::FaltaCliente => 'Falta el RUC o el nombre del cliente.',
            self::RucInvalido => 'El RUC no es correcto. Revisa sus 11 cifras.',
            self::AfectacionDesconocida => 'Un producto tiene un tipo de impuesto que SUNAT no reconoce.',
            self::TasasMezcladas => 'Hay productos con tasas de IGV distintas en el mismo comprobante.',
            self::NumeracionInvalida => 'La serie o el número del comprobante no tiene el formato de SUNAT.',
            self::DatosDelEmisor => 'Faltan datos de tu empresa: revisa el RUC, la razón social, la dirección y el código de establecimiento.',
            self::FormatoNoValido => 'El documento no cumple el formato que publica SUNAT.',
        };
    }
}
