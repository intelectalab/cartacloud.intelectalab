<?php

namespace Tests\Caja\Servidor;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Aislamiento\EmpresaDePrueba;

final readonly class TurnoDePrueba
{
    private function __construct(public string $id, public EmpresaDePrueba $empresa, public int $cajeroId, private string $dispositivoId) {}

    public static function abrir(EmpresaDePrueba $empresa, int $cajeroId, int $fondoCent = 20000): self
    {
        $turno = new self((string) Str::uuid(), $empresa, $cajeroId, (string) Str::uuid());
        $turno->crear('dispositivo', [
            'id' => $turno->dispositivoId, 'local_id' => $empresa->localId, 'caja_id' => $empresa->cajaId,
            'nombre' => 'Caja 1', 'modo' => 'caja', 'token_hash' => 'prueba',
        ]);
        $turno->crear('turno_caja', [
            'id' => $turno->id, 'local_id' => $empresa->localId, 'caja_id' => $empresa->cajaId, 'dispositivo_id' => $turno->dispositivoId,
            'dia_operativo' => '2026-12-30', 'abierto_por' => $cajeroId, 'abierto_en' => '2026-12-30 17:00+00', 'fondo_cent' => $fondoCent,
        ]);

        return $turno;
    }

    /** @param  array<string, mixed>  $datos */
    public function crear(string $tabla, array $datos): void
    {
        Tenancy::ejecutarComo($this->empresa->id, fn () => DB::table($tabla)->insert(['tenant_id' => $this->empresa->id, ...$datos]));
    }

    /** @param  array<string, mixed>  $datos */
    public function venta(array $datos = []): string
    {
        $id = (string) Str::uuid();
        $this->crear('venta', [
            'id' => $id, 'dia_operativo' => '2026-12-30', 'local_id' => $this->empresa->localId, 'caja_id' => $this->empresa->cajaId,
            'turno_id' => $this->id, 'dispositivo_id' => $this->dispositivoId, 'canal' => 'salon', 'abierta_en' => '2026-12-30 18:00+00', ...$datos,
        ]);

        return $id;
    }

    public function cobrar(string $forma, int $montoCent, bool $propina = false, string $estado = 'cobrada'): void
    {
        $this->crear('venta_pago', [
            'id' => (string) Str::uuid(), 'venta_id' => $this->venta(['estado' => $estado]), 'dia_operativo' => '2026-12-30',
            'forma' => $forma, 'monto_cent' => $montoCent, 'es_propina' => $propina,
        ]);
    }

    public function mover(string $tipo, int $montoCent): void
    {
        $this->crear('caja_movimiento', [
            'id' => (string) Str::uuid(), 'turno_id' => $this->id, 'tipo' => $tipo, 'monto_cent' => $montoCent, 'causa' => 'Prueba',
            'usuario_id' => $this->cajeroId, 'ocurrido_en' => '2026-12-30 19:00+00',
        ]);
    }

    /** @param  array<string, mixed>  $cambios */
    public function autorizacion(int $autorizadoPor, array $cambios = []): string
    {
        $id = (string) Str::uuid();
        $this->crear('autorizacion', [
            'id' => $id, 'local_id' => $this->empresa->localId, 'capacidad' => 'turno.cerrar_con_faltante',
            'solicitado_por' => $this->cajeroId, 'autorizado_por' => $autorizadoPor, 'via' => 'pin_en_dispositivo',
            'objeto_tipo' => 'turno_caja', 'objeto_id' => $this->id, 'ocurrido_en' => '2026-12-31 04:00+00', ...$cambios,
        ]);

        return $id;
    }

    public function guardado(): object
    {
        return Tenancy::ejecutarComo($this->empresa->id, fn () => DB::table('turno_caja')->where('id', $this->id)->sole());
    }

    /** @return list<array{int, int, int}> */
    public function declaraciones(): array
    {
        return Tenancy::ejecutarComo($this->empresa->id, fn () => DB::table('arqueo_detalle')
            ->where('turno_id', $this->id)->where('forma_pago', 'efectivo')->orderBy('numero')
            ->get()->map(fn (object $fila): array => [$fila->numero, $fila->declarado_cent, $fila->esperado_cent])->all());
    }
}
