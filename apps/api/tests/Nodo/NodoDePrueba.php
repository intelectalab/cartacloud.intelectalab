<?php

namespace Tests\Nodo;

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Aislamiento\EmpresaDePrueba;
use Tests\Dispositivos\EquipoDePrueba;

final readonly class NodoDePrueba
{
    private function __construct(public string $id, public string $token) {}

    public static function codigo(EmpresaDePrueba $empresa, string $quien = 'Ana'): string
    {
        return EquipoDePrueba::enElPanel($quien, 'nodos/enlace', ['local_id' => $empresa->localId])->assertCreated()->json('codigo_enlace');
    }

    public static function usarCodigo(string $codigo): TestResponse
    {
        return test()->withToken('')->postJson('v1/nodo/registro', ['codigo_enlace' => $codigo, 'version' => '0.1.0']);
    }

    public static function registrar(EmpresaDePrueba $empresa, string $quien = 'Ana'): self
    {
        $registro = self::usarCodigo(self::codigo($empresa, $quien))->assertCreated();

        return new self($registro->json('nodo_id'), $registro->json('token'));
    }

    /** @param  array<string, mixed>  $datos */
    public function contactar(array $datos = []): TestResponse
    {
        return $this->enviar('contacto', [
            'version' => '0.1.0', 'ip_local' => '192.168.1.20', 'marca' => null, 'impresoras' => [], 'impresoras_del_sistema' => [], 'resultados' => [], ...$datos,
        ]);
    }

    /**
     * @param  list<mixed>  $comandas
     * @param  list<array<string, mixed>>  $impresiones
     */
    public function subir(array $comandas, array $impresiones = []): TestResponse
    {
        return $this->enviar('comandas', ['comandas' => $comandas, 'impresiones' => $impresiones]);
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    public static function comanda(int $areaId, int $mozoId, array $cambios = []): array
    {
        return [
            'comanda_id' => (string) Str::uuid(), 'venta_id' => (string) Str::uuid(), 'area_preparacion_id' => $areaId, 'tanda' => 1, 'es_anadido' => false,
            'es_anulacion' => false, 'mesa_texto' => 'Mesa 1', 'mozo_id' => $mozoId, 'mozo' => 'Memo', 'enviada_en' => '2026-12-31T18:00:00.000Z',
            'recibida_en' => '2026-12-31T18:00:01.000Z', 'estado' => 'recibido', 'en_preparacion_en' => null, 'listo_en' => null, 'entregado_en' => null,
            'items' => [['id' => (string) Str::uuid(), 'linea_id' => (string) Str::uuid(), 'cantidad_mil' => 2000, 'texto' => 'Lomo saltado', 'modificadores' => ['A punto']]],
            ...$cambios,
        ];
    }

    /**
     * @param  array<string, mixed>  $comanda
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    public static function impresion(array $comanda, array $cambios = []): array
    {
        return [
            'trabajo_id' => (string) Str::uuid(), 'comanda_id' => $comanda['comanda_id'], 'intento' => 1, 'impresora_id' => null,
            'resultado' => 'impresa', 'error' => null, 'ocurrido_en' => '2026-12-31T18:00:02.000Z', ...$cambios,
        ];
    }

    /** @param  array<string, mixed>  $datos */
    private function enviar(string $ruta, array $datos): TestResponse
    {
        return test()->withToken($this->token)->postJson("v1/nodo/$ruta", $datos);
    }
}
