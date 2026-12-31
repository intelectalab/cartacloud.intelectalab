<?php

namespace Tests\Costeo\Servidor;

use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Application\Costeo\AdministrarOrdenes;
use Pos\Application\Costeo\AdministrarRecetas;
use Pos\Application\Costeo\ContarInventario;
use Pos\Application\Costeo\LineaPedida;
use Pos\Application\Costeo\OrdenPedida;
use Pos\Domain\Costeo\Ingrediente;
use Tests\Aislamiento\EmpresaDePrueba;

final class CostosDePrueba
{
    public static function agregarA(EmpresaDePrueba $empresa): EmpresaDePrueba
    {
        return Tenancy::ejecutarComo($empresa->id, function () use ($empresa): EmpresaDePrueba {
            PersonaActual::fijar((int) $empresa->usuarioId);
            DB::table('empresa_regimen')->insertOrIgnore(['tenant_id' => $empresa->id, 'regimen' => 'general', 'vigente_desde' => '2026-01-01']);
            $insumo = Cocina::insumo('Pollo', true);
            $ingrediente = [new Ingrediente(Cocina::insumo('Sal'), 1000, 10000)];
            app(AdministrarRecetas::class)->guardarDePreparacion($insumo, $ingrediente, 1000);
            app(AdministrarRecetas::class)->guardarDePlato((int) $empresa->productoId, $ingrediente);
            $recepcion = Cocina::comprar($empresa->localId, $insumo, 1000, 1000)->recepcionId;
            $conteo = app(ContarInventario::class)->abrir($empresa->localId);
            app(ContarInventario::class)->anotar($conteo, [$insumo => 1000]);
            $proveedor = Cocina::proveedor();
            $orden = app(AdministrarOrdenes::class)->emitir($empresa->localId, new OrdenPedida($proveedor, null, null, [new LineaPedida($insumo, 1000, 1000)]));
            $cuenta = (int) DB::table('cuenta_por_pagar')->where('recepcion_id', $recepcion)->value('id');
            $revision = DB::table('bandeja_revision')->insertGetId(['tenant_id' => $empresa->id, 'local_id' => $empresa->localId, 'tipo' => 'calculo_difiere', 'detalle' => '{}']);
            PersonaActual::olvidar();

            return $empresa->con(insumoId: $insumo, proveedorId: $proveedor, recepcionId: $recepcion, conteoId: $conteo, ordenId: $orden, cuentaId: $cuenta, revisionId: $revision);
        });
    }
}
