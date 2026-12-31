<?php

namespace Tests\Aislamiento;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Fabrica
{
    /** @var array<string, EmpresaDePrueba> */
    private static array $creadas = [];

    public static function empresaCompleta(string $ruc): EmpresaDePrueba
    {
        return self::$creadas[$ruc] ??= DB::connection('dueno')->transaction(
            fn (Connection $dueno) => self::crear($dueno, $ruc),
        );
    }

    private static function crear(Connection $dueno, string $ruc): EmpresaDePrueba
    {
        $id = $dueno->table('empresa')->insertGetId([
            'core_tenant_id' => (int) $ruc, 'ruc' => $ruc, 'razon_social' => 'Pollería', 'plan' => 'local',
        ]);
        $dueno->select("select set_config('app.tenant_id', ?, true)", [(string) $id]);

        $crear = fn (string $tabla, array $datos) => $dueno->table($tabla)->insertGetId(['tenant_id' => $id, ...$datos]);
        $localId = $crear('local', ['nombre' => 'Centro', 'direccion' => 'Av. Principal 123']);
        $cajaId = $crear('caja', ['local_id' => $localId, 'nombre' => 'Caja 1']);
        $ambienteId = $crear('ambiente', ['local_id' => $localId, 'nombre' => 'Salón', 'caja_id' => $cajaId]);
        $mesaId = $crear('mesa', ['ambiente_id' => $ambienteId, 'numero' => 1]);
        $crear('auditoria', ['accion' => 'receta.ver', 'creado_en' => '2026-12-15 12:00:00+00']);
        $ventaId = $crear('venta', [
            'id' => (string) Str::uuid(), 'dia_operativo' => '2026-12-15', 'local_id' => $localId, 'caja_id' => $cajaId,
            'mesa_id' => $mesaId, 'dispositivo_id' => (string) Str::uuid(), 'canal' => 'salon',
            'abierta_en' => '2026-12-15 12:00:00+00',
        ]);

        return new EmpresaDePrueba($id, $localId, $ambienteId, $mesaId, $cajaId, $ventaId);
    }
}
