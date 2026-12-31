<?php

namespace Tests\Reportes;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Cuenta
{
    private function __construct(public readonly string $id, public readonly int $localId, public readonly string $dia) {}

    /** @param  array<string, mixed>  $datos */
    public static function cobrada(int $localId, string $dia, string $cobro, array $datos = []): self
    {
        $cuenta = new self((string) Str::uuid(), $localId, $dia);
        self::guardar('venta', [
            'id' => $cuenta->id, 'dia_operativo' => $dia, 'local_id' => $localId, 'dispositivo_id' => (string) Str::uuid(), 'canal' => 'salon',
            'abierta_en' => $cobro, 'cobrada_en' => $cobro, 'estado' => 'cobrada', ...$datos,
        ]);

        return $cuenta;
    }

    /** @param  array<string, mixed>  $datos */
    public function con(?int $productoId, string $nombre, int $unidades, int $valorCent, int $igvCent, int $costoUnitMc = 0, array $datos = []): string
    {
        $id = (string) Str::uuid();
        self::guardar('venta_detalle', [
            'id' => $id, 'venta_id' => $this->id, 'dia_operativo' => $this->dia, 'producto_id' => $productoId, 'nombre' => $nombre,
            'cantidad_mil' => $unidades * 1000, 'precio_unit_cent' => intdiv($valorCent + $igvCent, $unidades), 'total_cent' => $valorCent + $igvCent,
            'afectacion_igv' => '10', 'tasa_bp' => 1050, 'valor_venta_cent' => $valorCent, 'igv_cent' => $igvCent, 'costo_unit_mc' => $costoUnitMc,
            'agregado_en' => "$this->dia 18:00+00", ...$datos,
        ]);

        return $id;
    }

    public function pagada(string $forma, int $montoCent, bool $esPropina = false): self
    {
        self::guardar('venta_pago', [
            'id' => (string) Str::uuid(), 'venta_id' => $this->id, 'dia_operativo' => $this->dia, 'forma' => $forma, 'monto_cent' => $montoCent, 'es_propina' => $esPropina,
        ]);

        return $this;
    }

    public function anular(string $cuando): self
    {
        DB::table('venta')->where('id', $this->id)->update(['estado' => 'anulada', 'anulado_en' => $cuando, 'anulado_motivo' => 'x']);

        return $this;
    }

    public function comprobante(string $tipo, string $emitido, int $valorCent, int $igvCent, ?string $modifica = null, int $recargoCent = 0): string
    {
        $serie = DB::table('serie_comprobante')->where('tenant_id', Tenancy::actual())->where('tipo', $tipo)->value('id') ?? DB::table('serie_comprobante')->insertGetId([
            'tenant_id' => Tenancy::actual(), 'tipo' => $tipo, 'serie' => "B0$tipo",
            'caja_id' => DB::table('caja')->where('local_id', $this->localId)->value('id'),
        ]);
        $id = (string) Str::uuid();
        self::guardar('comprobante', [
            'id' => $id, 'local_id' => $this->localId, 'venta_id' => $modifica === null ? $this->id : null, 'dia_operativo' => $modifica === null ? $this->dia : null,
            'serie_id' => $serie, 'tipo' => $tipo, 'serie' => "B0$tipo", 'correlativo' => DB::table('comprobante')->count() + 1, 'emitido_en' => $emitido,
            'importe_total_cent' => $valorCent + $igvCent + $recargoCent, 'regimen_igv' => 'restaurante_mype', 'modifica_id' => $modifica, 'dispositivo_id' => self::dispositivo($this->localId),
        ]);
        $lineas = [[$valorCent, $igvCent, false], ...($recargoCent > 0 ? [[$recargoCent, 0, true]] : [])];
        foreach ($lineas as $orden => [$valor, $igv, $esRecargo]) {
            self::guardar('comprobante_detalle', [
                'comprobante_id' => $id, 'orden' => $orden + 1, 'descripcion' => 'x', 'cantidad_mil' => 1000, 'precio_unit_cent' => $valor + $igv, 'valor_venta_cent' => $valor,
                'igv_cent' => $igv, 'tasa_bp' => 1050, 'afectacion_igv' => '10', 'es_recargo_consumo' => $esRecargo,
            ]);
        }

        return $id;
    }

    /** @param  array<string, mixed>  $datos */
    public static function anularItem(int $localId, string $detalleId, int $por, ?string $causa, array $datos = []): void
    {
        $despues = $causa !== null;
        $autorizacion = (string) Str::uuid();
        if ($despues) {
            self::guardar('autorizacion', [
                'id' => $autorizacion, 'local_id' => $localId, 'capacidad' => 'item.anular_enviado', 'objeto_tipo' => 'venta_detalle', 'objeto_id' => $detalleId,
                'solicitado_por' => $por, 'autorizado_por' => $por, 'via' => 'pin_en_dispositivo', 'ocurrido_en' => '2026-12-10 20:00+00',
            ]);
        }
        self::guardar('item_anulacion', [
            'id' => (string) Str::uuid(), 'local_id' => $localId, 'venta_detalle_id' => $detalleId, 'cantidad_mil' => 1000, 'despues_de_enviar' => $despues,
            'causa' => $causa ?? 'cliente_cambio', 'anulado_por' => $por, 'autorizacion_id' => $despues ? $autorizacion : null, 'ocurrido_en' => '2026-12-10 20:00+00', ...$datos,
        ]);
    }

    public static function dispositivo(int $localId): string
    {
        $id = DB::table('dispositivo')->where('local_id', $localId)->value('id');
        if ($id === null) {
            $id = (string) Str::uuid();
            self::guardar('dispositivo', ['id' => $id, 'local_id' => $localId, 'modo' => 'mozo', 'nombre' => 'Tablet', 'token_hash' => 'x']);
        }

        return $id;
    }

    /** @param  array<string, mixed>  $datos */
    public static function guardar(string $tabla, array $datos): void
    {
        DB::table($tabla)->insert(['tenant_id' => Tenancy::actual(), ...$datos]);
    }
}
