<?php

namespace Pos\Infrastructure\Comprobantes;

use Core\Sunat\Envio\ServicioDeSunat;
use Core\Sunat\Envio\ServicioWeb;
use Core\Sunat\Xml\ParametrosDelXml;
use LogicException;
use Pos\Domain\Comprobantes\PlazosDeSunat;

final class ConexionConSunat
{
    public static function ambiente(): ?string
    {
        $ambiente = config('sunat.ambiente');

        return is_string($ambiente) && array_key_exists($ambiente, config()->array('sunat.ambientes')) ? $ambiente : null;
    }

    public static function servicio(): ServicioDeSunat
    {
        $ambiente = self::ambiente() ?? throw new LogicException('El envío a SUNAT está apagado.');
        $consulta = config("sunat.ambientes.$ambiente.consulta");

        return new ServicioWeb(
            config()->string("sunat.ambientes.$ambiente.envio"),
            is_string($consulta) ? $consulta : null,
            config()->integer('sunat.segundos_de_conexion'),
            config()->integer('sunat.segundos_en_total'),
        );
    }

    public static function plazos(): PlazosDeSunat
    {
        return new PlazosDeSunat(
            config()->integer('sunat.dias_para_enviar'),
            config()->integer('sunat.dias_para_dar_de_baja'),
            config()->integer('sunat.segundos_entre_intentos'),
            config()->integer('sunat.espera_maxima'),
            config()->integer('sunat.intentos_como_maximo'),
        );
    }

    public static function parametros(): ParametrosDelXml
    {
        return new ParametrosDelXml(
            config()->string('sunat.codigo_del_recargo'),
            config()->string('sunat.documento_sin_cliente'),
            config()->string('sunat.nombre_sin_cliente'),
        );
    }
}
