<?php

namespace Tests\IA\Servidor;

use Illuminate\Support\Facades\DB;
use Pos\Application\IA\PreguntarALaIa;
use Pos\Application\IA\RespuestaDeIa;
use Pos\Domain\IA\Consulta;
use Pos\Domain\IA\EsquemaEstricto;
use Pos\Infrastructure\IA\Clave;
use Pos\Infrastructure\IA\ClaveGuardada;
use Pos\Infrastructure\IA\Proveedor;

final class Ia
{
    public const string CLAVE = 'clave-ficticia-solo-para-pruebas-123';

    public static function falsa(): ProveedorFalso
    {
        $falso = new ProveedorFalso;
        app()->instance(Proveedor::class, $falso);

        return $falso;
    }

    public static function guardarClave(string $clave = self::CLAVE): void
    {
        ClaveGuardada::reemplazar('openai', new Clave($clave));
    }

    public static function tope(int $mc, string $plan = 'local'): void
    {
        DB::table('nucleo.ia_tope_plan')->insert(['plan' => $plan, 'tope_mc' => $mc]);
    }

    public static function consulta(string $texto = 'Hola', int $maximoDeSalida = 1000): Consulta
    {
        return new Consulta('prueba', 'Repite el texto.', $texto, new EsquemaEstricto([
            'type' => 'object', 'properties' => ['texto' => ['type' => 'string']], 'required' => ['texto'], 'additionalProperties' => false,
        ]), [], $maximoDeSalida);
    }

    public static function preguntar(string $texto = 'Hola', int $maximoDeSalida = 1000): RespuestaDeIa
    {
        return app(PreguntarALaIa::class)->responder(self::consulta($texto, $maximoDeSalida));
    }

    /** @return list<array<string, mixed>> */
    public static function registros(): array
    {
        return DB::table('ia_inferencia')->orderBy('id')->get(['funcion', 'proveedor', 'modelo', 'tokens_entrada', 'tokens_salida', 'costo_mc', 'resultado'])
            ->map(fn (object $fila) => (array) $fila)->all();
    }

    public static function consumo(): ?int
    {
        return DB::table('ia_consumo_mes')->orderByDesc('mes')->value('costo_mc');
    }
}
