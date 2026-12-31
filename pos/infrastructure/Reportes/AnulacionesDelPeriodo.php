<?php

namespace Pos\Infrastructure\Reportes;

use Pos\Domain\Reportes\Proporcion;
use stdClass;

final class AnulacionesDelPeriodo
{
    private const string LINEAS = 'with '.HechosDeVenta::PEDIDO.<<<'SQL'
        , linea as (
            select d.id, v.mozo_id, v.cajero_id,
                d.enviado_cocina_en is not null or coalesce(bool_or(a.despues_de_enviar), false) as enviada,
                d.anulado_en is not null or count(a.id) > 0 as anulada,
                coalesce(bool_or(a.despues_de_enviar), d.enviado_cocina_en < d.anulado_en, false) as despues,
                coalesce(bool_or(a.despues_de_enviar and a.causa = 'error_comanda'), false) as error
            from venta v
            join lugar on lugar.id = v.local_id
            join venta_detalle d on d.tenant_id = v.tenant_id and d.venta_id = v.id and d.dia_operativo = v.dia_operativo
            left join item_anulacion a on a.tenant_id = d.tenant_id and a.venta_detalle_id = d.id
            where v.tenant_id = (select empresa from pedido)
                and v.dia_operativo between (select desde from pedido) and (select hasta from pedido)
            group by d.id, v.mozo_id, v.cajero_id
        )
        SQL;

    private const string TOTALES = <<<'SQL'

        select count(*) as pedidos, count(*) filter (where enviada) as enviados, count(*) filter (where anulada and not despues) as antes,
            count(*) filter (where anulada and despues) as despues, count(*) filter (where error) as errores,
            (select count(*) from venta v join lugar on lugar.id = v.local_id
                where v.tenant_id = (select empresa from pedido) and v.estado = 'anulada' and v.cobrada_en is not null
                    and v.anulado_en >= (select desde - 1 from pedido) and v.anulado_en < (select hasta + 3 from pedido)
                    and ((v.anulado_en at time zone lugar.zona) - lugar.corte)::date between (select desde from pedido) and (select hasta from pedido)
            ) as cuentas_anuladas,
            (select coalesce(sum(m.costo_cent), 0)::bigint from merma m join lugar on lugar.id = m.local_id
                where m.tenant_id = (select empresa from pedido) and m.clase = 'servicio'
                    and m.ocurrido_en >= (select desde - 1 from pedido) and m.ocurrido_en < (select hasta + 3 from pedido)
                    and ((m.ocurrido_en at time zone lugar.zona) - lugar.corte)::date between (select desde from pedido) and (select hasta from pedido)
            ) as merma_cent
        from linea
        SQL;

    private const string CAUSAS = <<<'SQL'

        select a.causa, count(*) filter (where not a.despues_de_enviar) as antes, count(*) filter (where a.despues_de_enviar) as despues
        from linea join item_anulacion a on a.tenant_id = (select empresa from pedido) and a.venta_detalle_id = linea.id
        group by a.causa
        order by count(*) desc, a.causa
        SQL;

    private const string PERSONAS = <<<'SQL'
        , atencion as (
            select mozo_id as usuario_id, 'Mozo' as rol, anulada, despues from linea where mozo_id is not null
            union all
            select cajero_id, 'Cajero', anulada, despues from linea where cajero_id is not null
        )
        select u.id as usuario_id, u.nombre, atencion.rol, count(*) as pedidos,
            count(*) filter (where anulada and not despues) as antes, count(*) filter (where anulada and despues) as despues
        from atencion
        join usuario u on u.tenant_id = (select empresa from pedido) and u.id = atencion.usuario_id
        group by u.id, u.nombre, atencion.rol
        order by u.nombre, atencion.rol, u.id
        SQL;

    /** @return array<string, mixed> */
    public static function resumen(Periodo $periodo, bool $veCostos): array
    {
        $fila = self::totales($periodo);

        return [
            'pedidos' => $fila->pedidos,
            'antes_de_enviar' => $fila->antes,
            'despues_de_enviar' => $fila->despues,
            'errores_de_comanda' => $fila->errores,
            'errores_de_comanda_bp' => Proporcion::enPuntosBasicos($fila->errores, $fila->enviados),
            'cuentas_anuladas' => $fila->cuentas_anuladas,
            'merma_de_servicio_cent' => $veCostos ? $fila->merma_cent : null,
            've_costos' => $veCostos,
            'causas' => array_map(fn (stdClass $causa): array => [
                'causa' => $causa->causa,
                'nombre' => self::nombreDeCausa($causa->causa),
                'antes_de_enviar' => $causa->antes,
                'despues_de_enviar' => $causa->despues,
            ], HechosDeVenta::ejecutar(self::LINEAS.self::CAUSAS, $periodo)),
        ];
    }

    /** @return array{tasa_local_bp: int|null, personas: list<array<string, mixed>>} */
    public static function porPersona(Periodo $periodo): array
    {
        $local = self::totales($periodo);
        $habitual = Proporcion::enPuntosBasicos($local->antes + $local->despues, $local->pedidos);

        return [
            'tasa_local_bp' => $habitual,
            'personas' => array_map(fn (stdClass $persona): array => [
                'usuario_id' => $persona->usuario_id,
                'nombre' => $persona->nombre,
                'rol' => $persona->rol,
                'pedidos' => $persona->pedidos,
                'antes_de_enviar_bp' => Proporcion::enPuntosBasicos($persona->antes, $persona->pedidos),
                'despues_de_enviar_bp' => Proporcion::enPuntosBasicos($persona->despues, $persona->pedidos),
                'desviacion_bp' => (int) Proporcion::enPuntosBasicos($persona->antes + $persona->despues, $persona->pedidos) - (int) $habitual,
            ], HechosDeVenta::ejecutar(self::LINEAS.self::PERSONAS, $periodo)),
        ];
    }

    private static function totales(Periodo $periodo): stdClass
    {
        return HechosDeVenta::ejecutar(self::LINEAS.self::TOTALES, $periodo)[0];
    }

    private static function nombreDeCausa(string $causa): string
    {
        return match ($causa) {
            'error_comanda' => 'Error de comanda',
            'cliente_cambio' => 'El cliente cambió de opinión',
            'demora' => 'Demora',
            'calidad' => 'Calidad',
            default => 'Otra causa',
        };
    }
}
