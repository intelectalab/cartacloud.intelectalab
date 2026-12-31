<?php

namespace Core\Sunat\Envio;

use RuntimeException;
use ZipArchive;

final class Paquete
{
    private const int MAXIMO_DE_BYTES = 5_000_000;

    public static function cerrar(string $archivo, string $xml): string
    {
        return self::enTemporal(function (string $ruta) use ($archivo, $xml): string {
            $zip = new ZipArchive;
            if ($zip->open($ruta, ZipArchive::OVERWRITE) !== true || ! $zip->addFromString("$archivo.xml", $xml) || ! $zip->close()) {
                throw new RuntimeException('No se pudo empaquetar el documento.');
            }

            return (string) file_get_contents($ruta);
        });
    }

    public static function abrir(string $contenido): ?string
    {
        return self::enTemporal(function (string $ruta) use ($contenido): ?string {
            file_put_contents($ruta, $contenido);
            $zip = new ZipArchive;
            if ($zip->open($ruta, ZipArchive::RDONLY) !== true) {
                return null;
            }
            try {
                for ($posicion = 0; $posicion < $zip->numFiles; $posicion++) {
                    $datos = $zip->statIndex($posicion);
                    if ($datos !== false && str_ends_with(strtolower($datos['name']), '.xml') && $datos['size'] <= self::MAXIMO_DE_BYTES) {
                        $texto = $zip->getFromIndex($posicion, self::MAXIMO_DE_BYTES);

                        return $texto === false ? null : $texto;
                    }
                }

                return null;
            } finally {
                $zip->close();
            }
        });
    }

    /**
     * @template T
     *
     * @param  callable(string): T  $trabajo
     * @return T
     */
    private static function enTemporal(callable $trabajo): mixed
    {
        $ruta = tempnam(sys_get_temp_dir(), 'cpe') ?: throw new RuntimeException('No hay espacio para empaquetar el documento.');
        try {
            return $trabajo($ruta);
        } finally {
            @unlink($ruta);
        }
    }
}
