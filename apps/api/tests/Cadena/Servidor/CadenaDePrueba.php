<?php

namespace Tests\Cadena\Servidor;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Aislamiento\EmpresaDePrueba;
use Tests\Aislamiento\Fabrica;

final class CadenaDePrueba
{
    public static function agregarA(EmpresaDePrueba $empresa): EmpresaDePrueba
    {
        $otra = Fabrica::empresaCompleta('20'.str_pad((string) (900000000 + $empresa->id % 1000000), 9, '0', STR_PAD_LEFT));
        $red = Tenancy::ejecutarComo($empresa->id, fn (): EmpresaDePrueba => self::crear($empresa, $otra));
        Tenancy::ejecutarComo($otra->id, fn (): int => self::poner('franquicia_contrato', [
            'matriz_empresa_id' => $empresa->id, 'matriz_nombre' => 'Marca', 'comparte_reportes' => true, 'aceptado_por' => self::poner('usuario', ['nombre' => 'Franco', 'usuario_pos' => 'Franco']),
        ]));

        return $red;
    }

    private static function crear(EmpresaDePrueba $empresa, EmpresaDePrueba $otra): EmpresaDePrueba
    {
        $plantilla = self::poner('checklist_plantilla', ['nombre' => 'Cierre', 'momento' => 'cierre']);
        $item = self::poner('checklist_item', ['plantilla_id' => $plantilla, 'texto' => 'Apagar la parrilla', 'orden' => 0]);
        $ejecucion = (string) Str::uuid();
        DB::table('checklist_ejecucion')->insert([
            'tenant_id' => $empresa->id, 'id' => $ejecucion, 'local_id' => $empresa->localId, 'plantilla_id' => $plantilla, 'usuario_id' => $empresa->usuarioId,
            'iniciado_en' => '2026-12-15 12:00+00', 'items' => json_encode([$item]),
        ]);
        DB::table('checklist_respuesta')->insert(['tenant_id' => $empresa->id, 'ejecucion_id' => $ejecucion, 'item_id' => $item, 'cumple' => true, 'foto_url' => 'data:']);
        $incidencia = self::poner('incidencia', ['local_id' => $empresa->localId, 'ejecucion_id' => $ejecucion, 'descripcion' => 'Fuga', 'reportado_por' => $empresa->usuarioId]);
        $franquicia = self::poner('red_franquicia', [
            'franquiciado_empresa_id' => $otra->id, 'nombre' => 'Norte', 'ruc' => '20999999999', 'razon_social' => 'Norte', 'regalia_bp' => 500, 'desde' => '2020-01-01', 'comparte_reportes' => true,
        ]);
        $regalia = self::poner('regalia', [
            'red_id' => $franquicia, 'desde' => '2026-11-01', 'hasta' => '2026-11-30', 'venta_neta_cent' => 1000, 'regalia_bp' => 500, 'marketing_bp' => 0,
            'regalia_cent' => 50, 'marketing_cent' => 0, 'ruc' => '20999999999', 'razon_social' => 'Norte', 'preparada_por' => $empresa->usuarioId,
        ]);
        $central = self::poner('local', ['nombre' => 'Central', 'direccion' => 'x', 'tipo' => 'cocina_central']);
        $lote = self::poner('lote_produccion', [
            'local_id' => $central, 'insumo_id' => $empresa->insumoId, 'receta_version_id' => DB::table('receta_version')->where('tenant_id', $empresa->id)->value('id'),
            'teorico_mil' => 1000, 'producido_mil' => 900, 'costo_total_cent' => 100, 'producido_en' => '2026-12-15 12:00+00', 'codigo_lote' => 'L261215-01',
        ]);
        $pedido = self::poner('pedido_central', ['local_origen_id' => $empresa->localId, 'central_id' => $central, 'pedido_en' => '2026-12-15 12:00+00']);
        self::poner('pedido_central_linea', ['pedido_id' => $pedido, 'insumo_id' => $empresa->insumoId, 'pedido_mil' => 100, 'lote_id' => $lote]);

        return $empresa->con(
            plantillaId: $plantilla, itemId: $item, ejecucionId: $ejecucion, incidenciaId: $incidencia, franquiciaId: $franquicia, regaliaId: $regalia, loteId: $lote, pedidoCentralId: $pedido,
        );
    }

    /** @param  array<string, mixed>  $datos */
    private static function poner(string $tabla, array $datos): int
    {
        return DB::table($tabla)->insertGetId(['tenant_id' => Tenancy::actual(), ...$datos]);
    }
}
