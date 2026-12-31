<?php

namespace Core\Sunat\Firma;

enum MotivoDeCertificado: string
{
    case ArchivoOClave = 'archivo_o_clave';
    case FormatoAntiguo = 'formato_antiguo';
    case SinClavePrivada = 'sin_clave_privada';
    case Vencido = 'vencido';
    case TodaviaNoVigente = 'todavia_no_vigente';
    case OtroRuc = 'otro_ruc';
    case NoFirma = 'no_firma';

    public function explicacion(): string
    {
        return match ($this) {
            self::ArchivoOClave => 'No se pudo abrir el certificado. Revisa que sea el archivo .pfx o .p12 y que su contraseña esté bien escrita.',
            self::FormatoAntiguo => 'El certificado usa un cifrado antiguo que ya no se puede leer. Pide a tu proveedor que lo exporte con cifrado AES.',
            self::SinClavePrivada => 'El archivo no trae la clave privada. Expórtalo otra vez incluyéndola.',
            self::Vencido => 'El certificado ya venció. Pide uno nuevo a tu proveedor.',
            self::TodaviaNoVigente => 'El certificado todavía no empieza a regir. Revisa desde qué fecha se puede usar.',
            self::OtroRuc => 'El certificado es de otro RUC. Sube el de tu empresa.',
            self::NoFirma => 'La clave privada no corresponde al certificado. Pide a tu proveedor que lo revise.',
        };
    }
}
