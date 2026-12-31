<?php

namespace Pos\Domain\Sitio;

final class ContenidoDelSitio
{
    private const array BLOQUES = [
        'portada', 'escena', 'tarjetas', 'pasos', 'comparacion', 'funciones', 'planes', 'preguntas',
        'articulos', 'llamado', 'formulario', 'texto', 'imagen', 'cifras',
    ];

    private const int TEXTO_MAXIMO = 20000;

    private const int IMAGEN_MAXIMA = 420000;

    private const int NIVELES = 8;

    private const string DESTINO = '~^(/(?!/)[^\s\\\\]*|\#[\w-]*|https://[^\s]+|mailto:[^\s]+|tel:\+?[0-9]+)$~';

    private const string IMAGEN = '~^data:image/(png|webp|jpeg);base64,[A-Za-z0-9+/=]+$~';

    /** @param  array<mixed>  $contenido */
    public static function problema(string $tipo, array $contenido): ?string
    {
        if ($tipo !== 'ajustes') {
            $secciones = $contenido['secciones'] ?? null;
            if (! is_array($secciones) || ! array_is_list($secciones) || count($secciones) > 40) {
                return 'Agrega entre 0 y 40 secciones.';
            }
            foreach ($secciones as $seccion) {
                if (! is_array($seccion) || ! in_array($seccion['tipo'] ?? null, self::BLOQUES, true)) {
                    return 'Una sección no es de un tipo conocido.';
                }
            }
        }

        return self::revisar($contenido, 0);
    }

    /** @param  array<mixed>  $datos */
    private static function revisar(array $datos, int $nivel): ?string
    {
        if ($nivel > self::NIVELES || count($datos) > 200) {
            return 'El contenido es demasiado largo. Divídelo en otra página.';
        }
        foreach ($datos as $clave => $valor) {
            $problema = match (true) {
                is_array($valor) => self::revisar($valor, $nivel + 1),
                ! is_string($valor) || $valor === '' => null,
                $clave === 'destino' => preg_match(self::DESTINO, $valor) === 1 ? null : "El enlace \"$valor\" no es válido. Usa una página, como /precios, o una dirección que empiece con https://.",
                $clave === 'imagen' => strlen($valor) <= self::IMAGEN_MAXIMA && preg_match(self::IMAGEN, $valor) === 1 ? null : 'Usa una imagen PNG, WebP o JPG de hasta 300 KB.',
                default => mb_strlen($valor) <= self::TEXTO_MAXIMO ? null : 'Un texto es demasiado largo. Divídelo en varias secciones.',
            };
            if ($problema !== null) {
                return $problema;
            }
        }

        return null;
    }
}
