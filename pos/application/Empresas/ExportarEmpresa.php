<?php

namespace Pos\Application\Empresas;

use Core\Audit\Bitacora;
use Core\Auth\Tenancy\Tenancy;
use Core\Billing\AccionDeSuscripcion;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Reportes\CeldaDeCsv;
use Pos\Infrastructure\Suscripcion\DatosDeEmpresa;
use RuntimeException;
use ZipArchive;

final class ExportarEmpresa
{
    private const string MARCA_UTF8 = "\xEF\xBB\xBF";

    public static function crear(string $motivo, string $hechoPor): string
    {
        $carpeta = sys_get_temp_dir().DIRECTORY_SEPARATOR.'exportacion-'.bin2hex(random_bytes(12));
        if (! mkdir($carpeta, 0700)) {
            throw new RuntimeException('No se pudo preparar la exportación.');
        }
        try {
            return DB::transaction(function () use ($carpeta, $motivo, $hechoPor): string {
                if (DB::transactionLevel() === 1) {
                    DB::statement('set transaction isolation level repeatable read');
                }
                Bitacora::registrar(AccionDeSuscripcion::Exportar, 'empresa', Tenancy::actual(), ['motivo' => $motivo, 'equipo' => $hechoPor]);
                $filas = [];
                foreach (DatosDeEmpresa::columnas() as $tabla => $columnas) {
                    $filas[$tabla] = self::escribir("$carpeta/$tabla.csv", $tabla, $columnas);
                }

                return self::comprimir($carpeta, $filas);
            });
        } finally {
            array_map(unlink(...), glob("$carpeta/*.csv") ?: []);
            rmdir($carpeta);
        }
    }

    /** @param  list<string>  $columnas */
    private static function escribir(string $ruta, string $tabla, array $columnas): int
    {
        $archivo = fopen($ruta, 'w') ?: throw new RuntimeException('No se pudo escribir la exportación.');
        try {
            fwrite($archivo, self::MARCA_UTF8);
            fputcsv($archivo, $columnas, escape: '', eol: "\r\n");

            return DatosDeEmpresa::leer($tabla, $columnas, function (array $fila) use ($archivo): void {
                fputcsv($archivo, array_map(CeldaDeCsv::escribir(...), array_values($fila)), escape: '', eol: "\r\n");
            });
        } finally {
            fclose($archivo);
        }
    }

    /** @param  array<string, int>  $filas */
    private static function comprimir(string $carpeta, array $filas): string
    {
        $ruta = "$carpeta.zip";
        $archivo = new ZipArchive;
        if ($archivo->open($ruta, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('No se pudo crear el archivo de la exportación.');
        }
        foreach (array_keys($filas) as $tabla) {
            $archivo->addFile("$carpeta/$tabla.csv", "$tabla.csv");
        }
        $archivo->addFromString('LEEME.txt', self::explicacion($filas));
        if (! $archivo->close()) {
            throw new RuntimeException('No se pudo cerrar el archivo de la exportación.');
        }

        return $ruta;
    }

    /** @param  array<string, int>  $filas */
    private static function explicacion(array $filas): string
    {
        $lineas = array_map(fn (string $tabla, int $total): string => "$tabla.csv: $total", array_keys($filas), $filas);

        return self::MARCA_UTF8.implode("\r\n", [
            'Datos completos de la empresa en CartaCloud.',
            'Generado el '.now('America/Lima')->format('d/m/Y H:i').', hora de Lima.',
            'Los importes que terminan en _cent están en céntimos y los que terminan en _mc, en milésimos de céntimo.',
            'Las fechas con hora están en UTC. No se incluyen contraseñas, PIN ni otras claves.',
            '',
            'Filas de cada archivo:',
            ...$lineas,
            '',
        ]);
    }
}
