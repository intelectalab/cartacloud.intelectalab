<?php

namespace Pos\Infrastructure\Reportes;

use Carbon\CarbonInterface;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Permisos\PermisosDePersona;
use Pos\Infrastructure\Permisos\Local;
use stdClass;

final class AvisosVigentes
{
    private const array QUIEN_LO_VE = [
        'comprobante_rechazado' => [Capacidad::ReporteOperativo, Capacidad::ComprobanteAnular],
        'venta_por_revisar' => [Capacidad::ReporteOperativo],
        'caja_sin_cerrar' => [Capacidad::ReporteOperativo, Capacidad::TurnoCerrar],
        'stock_negativo' => [Capacidad::ReporteOperativo, Capacidad::InventarioMover, Capacidad::InventarioContar],
        'stock_bajo' => [Capacidad::ReporteOperativo, Capacidad::InventarioMover, Capacidad::InventarioContar],
        'incidencia_abierta' => [Capacidad::ReporteOperativo],
    ];

    private const array CONSULTAS = [
        'incidencia_abierta' => <<<'SQL'
            select i.local_id, i.descripcion as nombre, i.creado_en::text as orden
            from incidencia i where i.tenant_id = :empresa and i.estado <> 'resuelta' and :ahora::timestamptz is not null
            SQL,
        'comprobante_rechazado' => <<<'SQL'
            select c.local_id, c.serie || '-' || lpad(c.correlativo::text, 8, '0') as nombre, c.emitido_en::text as orden
            from comprobante c where c.tenant_id = :empresa and c.estado = 'rechazado' and :ahora::timestamptz is not null
            SQL,
        'venta_por_revisar' => <<<'SQL'
            select b.local_id, to_char(b.creado_en at time zone e.zona_horaria, 'DD/MM HH24:MI') as nombre, b.creado_en::text as orden
            from bandeja_revision b
            join empresa e on e.id = b.tenant_id
            where b.tenant_id = :empresa and b.resuelto_en is null and b.tipo not in ('stock_negativo', 'comprobante_rechazado') and :ahora::timestamptz is not null
            SQL,
        'caja_sin_cerrar' => <<<'SQL'
            select t.local_id, caja.nombre, t.abierto_en::text as orden
            from turno_caja t
            join caja on caja.tenant_id = t.tenant_id and caja.id = t.caja_id
            join local l on l.tenant_id = t.tenant_id and l.id = t.local_id
            join empresa e on e.id = t.tenant_id
            where t.tenant_id = :empresa and t.estado = 'abierto'
                and t.dia_operativo < ((:ahora::timestamptz at time zone e.zona_horaria) - l.hora_corte::interval)::date
            SQL,
        'stock_negativo' => <<<'SQL'
            select a.local_id, i.nombre, i.nombre as orden
            from insumo_stock s
            join almacen a on a.tenant_id = s.tenant_id and a.id = s.almacen_id
            join insumo i on i.tenant_id = s.tenant_id and i.id = s.insumo_id and i.activo
            where s.tenant_id = :empresa and s.cantidad_mil < 0 and :ahora::timestamptz is not null
            SQL,
        'stock_bajo' => <<<'SQL'
            select a.local_id, i.nombre, i.nombre as orden
            from insumo_stock s
            join almacen a on a.tenant_id = s.tenant_id and a.id = s.almacen_id
            join insumo i on i.tenant_id = s.tenant_id and i.id = s.insumo_id and i.activo
            where s.tenant_id = :empresa and s.cantidad_mil >= 0 and s.cantidad_mil < i.stock_minimo_mil and :ahora::timestamptz is not null
            SQL,
    ];

    /** @return list<array{tipo: string, local_id: int, local: string, cantidad: int, nombres: list<string>}> */
    public static function para(PermisosDePersona $permisos, CarbonInterface $ahora): array
    {
        $locales = Local::query()->where('activo', true)->orderBy('nombre')->orderBy('id')->get(['id', 'nombre']);
        $avisos = [];
        foreach (self::CONSULTAS as $tipo => $consulta) {
            $visibles = $locales->filter(fn (Local $local): bool => array_any(
                self::QUIEN_LO_VE[$tipo],
                fn (Capacidad $capacidad): bool => $permisos->tiene($capacidad, $local->id),
            ));
            if ($visibles->isEmpty()) {
                continue;
            }
            $filas = collect(DB::select("select * from ($consulta) avisos order by orden, nombre", [
                'empresa' => Tenancy::actual(), 'ahora' => $ahora->toIso8601String(),
            ]))->groupBy('local_id');
            foreach ($visibles as $local) {
                $suyas = $filas->get($local->id);
                if ($suyas !== null) {
                    $avisos[] = [
                        'tipo' => $tipo,
                        'local_id' => $local->id,
                        'local' => $local->nombre,
                        'cantidad' => $suyas->count(),
                        'nombres' => array_values($suyas->take(3)->map(fn (stdClass $fila): string => $fila->nombre)->all()),
                    ];
                }
            }
        }

        return $avisos;
    }
}
