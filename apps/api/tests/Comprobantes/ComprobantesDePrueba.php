<?php

namespace Tests\Comprobantes;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Aislamiento\EmpresaDePrueba;

final class ComprobantesDePrueba
{
    public static function agregarA(EmpresaDePrueba $empresa): EmpresaDePrueba
    {
        return Tenancy::ejecutarComo($empresa->id, function () use ($empresa): EmpresaDePrueba {
            $id = (string) Str::uuid();
            $serieId = DB::table('serie_comprobante')->insertGetId([
                'tenant_id' => $empresa->id, 'caja_id' => $empresa->cajaId, 'tipo' => '03', 'serie' => 'BP01', 'emisor' => 'panel', 'ultimo_correlativo_recibido' => 1,
            ]);
            DB::table('comprobante')->insert([
                'id' => $id, 'tenant_id' => $empresa->id, 'local_id' => $empresa->localId, 'venta_id' => $empresa->ventaId, 'dia_operativo' => DB::table('venta')->where('id', $empresa->ventaId)->value('dia_operativo'), 'tipo' => '03',
                'serie_id' => $serieId, 'serie' => 'BP01', 'correlativo' => 1, 'emitido_en' => '2026-01-01 12:00:00-05', 'regimen_igv' => 'general',
                'total_exonerado_cent' => 7000, 'importe_total_cent' => 7000, 'emitido_por' => $empresa->usuarioId, 'hash' => 'resumen',
            ]);
            foreach (['xml', 'constancia'] as $clase) {
                DB::table('comprobante_archivo')->insert(['tenant_id' => $empresa->id, 'comprobante_id' => $id, 'clase' => $clase, 'nombre' => $clase, 'contenido' => '<a/>']);
            }

            return $empresa->con(comprobanteId: $id);
        });
    }
}
