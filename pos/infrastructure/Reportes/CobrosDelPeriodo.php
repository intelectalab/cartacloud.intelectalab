<?php

namespace Pos\Infrastructure\Reportes;

use Pos\Domain\Caja\FormaDePago;
use stdClass;

final readonly class CobrosDelPeriodo
{
    private const string PAGOS = <<<'SQL'

        select p.forma, coalesce(sum(h.signo * p.monto_cent), 0)::bigint as importe_cent,
            coalesce(sum(h.signo * p.monto_cent) filter (where p.es_propina), 0)::bigint as propina_cent
        from hecho h
        join venta_pago p on p.tenant_id = (select empresa from pedido) and p.venta_id = h.id and p.dia_operativo = h.dia_operativo
        group by p.forma
        having sum(h.signo * p.monto_cent) <> 0
        order by importe_cent desc, p.forma
        SQL;

    /** @param  list<array{forma: string, nombre: string, importe_cent: int}>  $formas */
    private function __construct(public array $formas, public int $cobradoCent, public int $propinaCent, public int $cortesiaCent) {}

    public static function de(Periodo $periodo): self
    {
        $pagos = collect(HechosDeVenta::consultar(self::PAGOS, $periodo));
        [$cortesia, $cobros] = $pagos->partition(fn (stdClass $pago): bool => $pago->forma === FormaDePago::Cortesia->value);

        return new self(
            array_values($cobros->map(fn (stdClass $pago): array => [
                'forma' => $pago->forma,
                'nombre' => self::nombre(FormaDePago::from($pago->forma)),
                'importe_cent' => $pago->importe_cent,
            ])->all()),
            (int) $cobros->sum('importe_cent'),
            (int) $cobros->sum('propina_cent'),
            (int) $cortesia->sum('importe_cent'),
        );
    }

    private static function nombre(FormaDePago $forma): string
    {
        return match ($forma) {
            FormaDePago::Efectivo => 'Efectivo',
            FormaDePago::Tarjeta => 'Tarjeta',
            FormaDePago::Yape => 'Yape',
            FormaDePago::Plin => 'Plin',
            FormaDePago::Transferencia => 'Transferencia',
            FormaDePago::TarjetaRegalo => 'Tarjeta de regalo',
            FormaDePago::Cortesia => 'Cortesía',
        };
    }
}
