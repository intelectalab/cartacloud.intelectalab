<?php

namespace Tests\Personal\Servidor;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Infrastructure\Personal\CostoPorHora;
use Pos\Infrastructure\Personal\MarcacionGuardada;
use Tests\Aislamiento\EmpresaDePrueba;
use Tests\Caja\Servidor\TurnoDePrueba;
use Tests\Permisos\Servidor\Equipo;

final class PersonalDePrueba
{
    /** @return array<string, int|string> */
    public static function crear(EmpresaDePrueba $empresa): array
    {
        $persona = Tenancy::ejecutarComo($empresa->id, fn (): int => Equipo::persona('Reparto'));
        $liquidar = fn (string $tipo): int => Tenancy::ejecutarComo($empresa->id, function () use ($empresa, $persona, $tipo): int {
            $id = DB::table('liquidacion')->insertGetId([
                'tenant_id' => $empresa->id, 'local_id' => $empresa->localId, 'tipo' => $tipo, 'desde' => '2026-11-01', 'hasta' => '2026-11-30',
                'pozo_cent' => 1000, 'regla' => 'horas', 'estado' => 'cerrada', 'cerrada_por' => $persona, 'cerrada_en' => '2026-12-01 12:00+00',
            ]);
            DB::table('liquidacion_linea')->insert([
                'tenant_id' => $empresa->id, 'liquidacion_id' => $id, 'usuario_id' => $persona, 'nombre' => 'Reparto', 'horas_mil' => 1000, 'monto_cent' => 1000,
            ]);

            return $id;
        });

        return ['turnoId' => TurnoDePrueba::abrir($empresa, $persona)->id, 'propinaId' => $liquidar('propina'), 'recargoId' => $liquidar('recargo_consumo')];
    }

    public static function marca(EmpresaDePrueba $empresa, int $personaId, string $tipo, string $enLima, ?int $localId = null): string
    {
        return Tenancy::ejecutarComo($empresa->id, fn (): string => MarcacionGuardada::query()->create([
            'local_id' => $localId ?? $empresa->localId, 'usuario_id' => $personaId, 'tipo' => $tipo, 'ocurrido_en' => "$enLima-05:00",
        ])->id);
    }

    public static function jornada(EmpresaDePrueba $empresa, int $personaId, string $entrada, string $salida, ?int $localId = null): void
    {
        self::marca($empresa, $personaId, 'entrada', $entrada, $localId);
        self::marca($empresa, $personaId, 'salida', $salida, $localId);
    }

    public static function costo(EmpresaDePrueba $empresa, int $personaId, int $centimos, string $desde): void
    {
        Tenancy::ejecutarComo($empresa->id, function () use ($personaId, $centimos, $desde): void {
            CostoPorHora::query()->create(['usuario_id' => $personaId, 'costo_hora_cent' => $centimos, 'vigente_desde' => $desde, 'registrado_por' => $personaId]);
            DB::table('usuario')->where('id', $personaId)->update(['costo_hora_cent' => $centimos]);
        });
    }

    /** @param  array<string, mixed>  $datos */
    public static function venta(EmpresaDePrueba $empresa, string $dia, array $datos = [], int $propinaCent = 0, ?int $localId = null): void
    {
        Tenancy::ejecutarComo($empresa->id, function () use ($empresa, $dia, $datos, $propinaCent, $localId): void {
            $id = (string) Str::uuid();
            DB::table('venta')->insert([
                'id' => $id, 'tenant_id' => $empresa->id, 'dia_operativo' => $dia, 'local_id' => $localId ?? $empresa->localId,
                'dispositivo_id' => (string) Str::uuid(), 'canal' => 'mostrador', 'abierta_en' => "$dia 18:00+00", 'estado' => 'cobrada', ...$datos,
            ]);
            foreach (array_filter([[5000, false], [$propinaCent, true]], fn (array $pago): bool => $pago[0] > 0) as [$monto, $esPropina]) {
                DB::table('venta_pago')->insert([
                    'id' => (string) Str::uuid(), 'tenant_id' => $empresa->id, 'venta_id' => $id, 'dia_operativo' => $dia,
                    'forma' => 'tarjeta', 'monto_cent' => $monto, 'es_propina' => $esPropina,
                ]);
            }
        });
    }
}
