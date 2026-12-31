<?php

namespace Tests\Dispositivos;

use Core\Auth\Acceso\Token;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pos\Application\Dispositivos\TokenDeDispositivo;
use Pos\Infrastructure\Dispositivos\Dispositivo;
use Tests\Acceso\Entrada;
use Tests\Aislamiento\EmpresaDePrueba;

final class EquipoDePrueba
{
    private int $secuencia = 0;

    private function __construct(public readonly EmpresaDePrueba $empresa, public readonly string $id, public readonly string $token, public readonly int $personaId) {}

    public static function enlace(EmpresaDePrueba $empresa, string $quien): string
    {
        return self::enElPanel($quien, "cajas/$empresa->cajaId/enlace")->assertCreated()->json('codigo_enlace');
    }

    public static function usarCodigo(string $codigo, string $nombre = 'Caja principal'): TestResponse
    {
        return test()->withToken('')->postJson('v1/dispositivos/registro', ['codigo_enlace' => $codigo, 'nombre' => $nombre, 'version_app' => '1.0.0']);
    }

    public static function registrar(EmpresaDePrueba $empresa, string $quien, int $personaId): self
    {
        $registro = self::usarCodigo(self::enlace($empresa, $quien))->assertCreated();

        return new self($empresa, $registro->json('dispositivo_id'), $registro->json('token'), $personaId);
    }

    public static function tokenDelActivo(EmpresaDePrueba $empresa): string
    {
        return Tenancy::ejecutarComo($empresa->id, function () use ($empresa): string {
            $equipo = Dispositivo::query()->where('caja_id', $empresa->cajaId)->whereNull('revocado_en')->sole();
            $token = TokenDeDispositivo::nuevo($equipo->id);
            $equipo->update(['token_hash' => Token::resumen($token)]);

            return $token;
        });
    }

    /** @param  array<string, mixed>  $datos */
    public static function enElPanel(string $quien, string $ruta, array $datos = [], string $metodo = 'POST'): TestResponse
    {
        return test()->withToken(Entrada::token($quien))->json($metodo, "v1/$ruta", $datos, ['Idempotency-Key' => (string) Str::uuid()]);
    }

    public function descargar(?string $marca = null): TestResponse
    {
        return test()->withToken($this->token)->getJson('v1/sync/descarga'.($marca === null ? '' : "?desde=$marca"));
    }

    /** @param  list<array<string, mixed>>  $operaciones */
    public function subir(array $operaciones, ?string $hora = null): TestResponse
    {
        return test()->withToken($this->token)->postJson('v1/sync/carga', [
            'hora_dispositivo' => $hora ?? now('UTC')->toIso8601ZuluString('millisecond'), 'operaciones' => $operaciones,
        ]);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    public function operacion(string $tipo, array $datos, array $cambios = []): array
    {
        return [
            'operacion_uuid' => (string) Str::uuid(), 'tipo' => $tipo, 'secuencia_local' => ++$this->secuencia,
            'hora_dispositivo' => now('UTC')->toIso8601ZuluString('millisecond'), 'usuario_id' => $this->personaId, 'datos' => $datos, ...$cambios,
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    public function hacer(string $tipo, array $datos, array $cambios = []): array
    {
        return $this->subir([$this->operacion($tipo, $datos, $cambios)])->assertOk()->json('resultados.0');
    }

    public function abrirTurno(int $fondoCent = 10000): string
    {
        $turnoId = (string) Str::uuid();
        $resultado = $this->hacer('turno.abrir', [
            'turno_id' => $turnoId, 'dia_operativo' => self::hoy(), 'abierto_en' => now('UTC')->toIso8601ZuluString(), 'fondo_cent' => $fondoCent,
        ]);
        expect($resultado)->toMatchArray(['resultado' => 'aceptada']);

        return $turnoId;
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @param  array<string, mixed>  $linea
     * @return array<string, mixed>
     */
    public function venta(string $turnoId, array $cambios = [], array $linea = []): array
    {
        $ahora = now('UTC')->toIso8601ZuluString();
        $linea = [
            'id' => (string) Str::uuid(), 'nombre' => 'Lomo saltado', 'cantidad_mil' => 2000, 'precio_unit_cent' => 3500, 'total_cent' => 7000,
            'afectacion_igv' => '20', 'tasa_bp' => 0, 'valor_venta_cent' => 7000, 'igv_cent' => 0, 'agregado_en' => $ahora, ...$linea,
        ];

        return [
            'venta_id' => (string) Str::uuid(), 'dia_operativo' => self::hoy(), 'turno_id' => $turnoId, 'canal' => 'salon', 'mesa_id' => $this->empresa->mesaId,
            'abierta_en' => $ahora, 'cobrada_en' => $ahora, 'lineas' => [$linea],
            'pagos' => [['id' => (string) Str::uuid(), 'forma' => 'efectivo', 'monto_cent' => $linea['total_cent'], 'recibido_cent' => $linea['total_cent'], 'vuelto_cent' => 0]],
            'totales' => ['consumo_cent' => $linea['total_cent'], 'descuento_cent' => 0, 'recargo_cent' => 0, 'icbper_cent' => 0, 'propina_cent' => 0, 'total_cent' => $linea['total_cent']],
            ...$cambios,
        ];
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    public function comprobante(array $venta, string $serie, int $correlativo, array $cambios = []): array
    {
        return [
            'comprobante_id' => (string) Str::uuid(), 'venta_id' => $venta['venta_id'], 'tipo' => '03', 'serie' => $serie, 'correlativo' => $correlativo,
            'emitido_en' => $venta['cobrada_en'], 'regimen_igv' => 'general', 'total_exonerado_cent' => 7000, 'importe_total_cent' => 7000,
            'detalle' => [['descripcion' => 'Lomo saltado', 'cantidad_mil' => 2000, 'precio_unit_cent' => 3500, 'valor_venta_cent' => 7000, 'igv_cent' => 0, 'tasa_bp' => 0, 'afectacion_igv' => '20']],
            ...$cambios,
        ];
    }

    private static function hoy(): string
    {
        return now('America/Lima')->toDateString();
    }
}
