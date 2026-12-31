<?php

namespace Tests\Comprobantes;

use Closure;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pos\Domain\Permisos\RolDeFabrica;
use stdClass;
use Tests\Acceso\Entrada;
use Tests\Aislamiento\EmpresaDePrueba;
use Tests\Dispositivos\EquipoDePrueba;
use Tests\Sunat\Papeles;

final class Local
{
    public const array CLIENTE = ['tipo_doc' => '6', 'num_doc' => '20131312955', 'nombre' => 'Cliente S.A.', 'direccion' => 'Jr. Uno 1'];

    /** @var array<string, int> */
    private array $numeros = [];

    private function __construct(public readonly EmpresaDePrueba $empresa, public readonly EquipoDePrueba $equipo, public readonly string $turno, private readonly string $quien) {}

    public static function abrir(EmpresaDePrueba $empresa, string $quien = 'Ana'): self
    {
        $persona = Entrada::persona($empresa->id, $quien, RolDeFabrica::Dueno);
        Tenancy::ejecutarComo($empresa->id, function () use ($empresa, $persona): void {
            if (DB::table('empresa_regimen')->where('tenant_id', $empresa->id)->doesntExist()) {
                DB::table('empresa_regimen')->insert(['tenant_id' => $empresa->id, 'regimen' => 'general', 'vigente_desde' => '2026-01-01', 'registrado_por' => $persona]);
            }
        });
        $equipo = EquipoDePrueba::registrar($empresa, $quien, $persona);

        return new self($empresa, $equipo, $equipo->abrirTurno(), $quien);
    }

    public function conCertificado(): self
    {
        $this->api('configuracion/sunat/credencial', ['certificado' => base64_encode(Papeles::pfx($this->dentro(fn (): string => DB::table('empresa')->where('id', $this->empresa->id)->value('ruc')))), 'contrasena' => Papeles::CONTRASENA, 'usuario_sol' => 'prueba01', 'clave_sol' => 'no-es-real'])->assertOk();

        return $this;
    }

    /** @param  array<string, mixed>  $cambios */
    public function vender(string $tipo = '03', array $cambios = [], array $linea = []): string
    {
        $venta = $this->equipo->venta($this->turno, $cambios, $linea);
        expect($this->equipo->hacer('venta.registrar', $venta)['resultado'])->toBe('aceptada');
        $serie = $tipo === '01' ? 'F001' : 'B001';
        $comprobante = $this->equipo->comprobante($venta, $serie, $this->siguiente($serie), ['tipo' => $tipo, ...$tipo === '01' ? ['cliente' => self::CLIENTE] : []]);
        expect($this->equipo->hacer('comprobante.emitir', $comprobante)['resultado'])->toBe('aceptada');

        return $comprobante['comprobante_id'];
    }

    public function siguiente(string $serie): int
    {
        return $this->numeros[$serie] = ($this->numeros[$serie] ?? 0) + 1;
    }

    /** @param  array<string, mixed>  $datos */
    public function api(string $ruta, array $datos = [], string $metodo = 'POST'): TestResponse
    {
        return EquipoDePrueba::enElPanel($this->quien, $ruta, $datos, $metodo);
    }

    public function ver(string $comprobanteId): array
    {
        return $this->api("comprobantes/$comprobanteId", metodo: 'GET')->assertOk()->json();
    }

    public function fila(string $comprobanteId): stdClass
    {
        return $this->dentro(fn () => DB::table('comprobante')->where('id', $comprobanteId)->sole());
    }

    public function dentro(Closure $accion): mixed
    {
        return Tenancy::ejecutarComo($this->empresa->id, $accion);
    }

    public static function enviar(): void
    {
        test()->artisan('sunat:enviar')->assertSuccessful();
    }

    /** @return array<string, mixed> */
    public function nota(string $comprobanteId, string $serie, array $cambios = []): array
    {
        return [
            'nota_id' => (string) Str::uuid(), 'comprobante_id' => $comprobanteId, 'serie' => $serie, 'correlativo' => $this->siguiente($serie),
            'emitido_en' => now('UTC')->toIso8601ZuluString(), 'motivo_codigo' => '01', 'motivo' => 'El cliente cambió de idea', 'importe_total_cent' => 7000, ...$cambios,
        ];
    }
}
