<?php

namespace Pos\Api\Configuracion;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class ImagenIncrustada implements ValidationRule
{
    private const int PESO_MAXIMO = 300 * 1024;

    private const array TIPOS = [IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $valida = is_string($value) && preg_match('#^data:(image/(?:png|webp));base64,(.+)\z#', $value, $partes) === 1;
        $contenido = $valida ? base64_decode($partes[2], true) : false;
        $datos = $contenido === false || strlen($contenido) > self::PESO_MAXIMO ? false : @getimagesizefromstring($contenido);
        if (! $valida || $datos === false || (self::TIPOS[$datos[2]] ?? null) !== $partes[1]) {
            $fail('Usa una imagen PNG o WebP de hasta 300 KB.');
        }
    }
}
