<?php

namespace Tests\Clientes;

use Carbon\CarbonImmutable;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pos\Application\Clientes\AdministrarClientes;
use Pos\Application\Clientes\TarjetasDeRegalo;
use Pos\Application\Eventos\AdministrarCotizaciones;
use Tests\Acceso\Entrada;
use Tests\Aislamiento\EmpresaDePrueba;

final class ClientesDePrueba
{
    /** @param  array<string, mixed>  $datos */
    public static function pedir(string $metodo, string $ruta, array $datos = [], string $quien = 'Ana'): TestResponse
    {
        return test()->withToken(Entrada::token($quien))->json($metodo, "v1/$ruta", $datos, ['Idempotency-Key' => (string) Str::uuid()]);
    }

    public static function agregarA(EmpresaDePrueba $empresa): EmpresaDePrueba
    {
        return $empresa->con(...self::crear($empresa, (int) $empresa->usuarioId));
    }

    /** @return array<string, int> */
    public static function crear(EmpresaDePrueba $empresa, int $personaId): array
    {
        return Tenancy::ejecutarComo($empresa->id, function () use ($empresa, $personaId): array {
            PersonaActual::fijar($personaId);
            $cliente = AdministrarClientes::crear(['nombre' => 'Rosa Quispe', 'tipo_doc' => '1', 'num_doc' => '45678912'])->id;
            $tarjeta = TarjetasDeRegalo::emitir(20000, null, $cliente)->id;
            $cotizacion = app(AdministrarCotizaciones::class)->crear([
                'local_id' => $empresa->localId, 'cliente_id' => $cliente, 'cliente_nombre' => 'Rosa Quispe', 'tipo_evento' => 'Boda', 'personas' => 100,
                'fecha_evento' => CarbonImmutable::now()->addDays(60), 'vigente_hasta' => CarbonImmutable::now()->addDays(20)->toDateString(),
            ])->id;
            PersonaActual::olvidar();

            return ['clienteId' => $cliente, 'tarjetaId' => $tarjeta, 'cotizacionId' => $cotizacion];
        });
    }
}
