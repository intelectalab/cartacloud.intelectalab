<?php

namespace Pos\Infrastructure\Comprobantes;

use Illuminate\Database\Eloquent\Builder;
use Pos\Domain\Comprobantes\EstadoDelComprobante;

final class PorAtender
{
    private const string NOTA_SIN_ORIGINAL = 'original_no_vale';

    /** @return Builder<Comprobante> */
    public static function deLocal(?int $localId, string $desde, string $hasta): Builder
    {
        $observados = Comprobante::emitidosEntre($desde, $hasta)->select('id')->where('estado', EstadoDelComprobante::Observado->value);

        return Comprobante::query()
            ->when($localId !== null, fn (Builder $filas) => $filas->where('local_id', $localId))
            ->where(fn (Builder $filas) => $filas
                ->where(self::rechazadoSinReemplazo(...))
                ->orWhere(self::sinRespuesta(...))
                ->orWhereIn('id', $observados));
    }

    /** @param  Builder<Comprobante>  $filas */
    private static function rechazadoSinReemplazo(Builder $filas): void
    {
        $filas->where('estado', EstadoDelComprobante::Rechazado->value)
            ->whereNotExists(Comprobante::query()->from('comprobante as otro')->selectRaw('1')
                ->whereColumn('otro.tenant_id', 'comprobante.tenant_id')->whereColumn('otro.venta_id', 'comprobante.venta_id')
                ->whereRaw('otro.modifica_id is not distinct from comprobante.modifica_id')
                ->whereColumn('otro.id', '<>', 'comprobante.id')->whereColumn('otro.recibido_en', '>=', 'comprobante.recibido_en')->whereIn('otro.estado', EstadoDelComprobante::vigentes())->toBase());
    }

    /** @param  Builder<Comprobante>  $filas */
    private static function sinRespuesta(Builder $filas): void
    {
        $filas->whereIn('estado', [EstadoDelComprobante::Emitido->value, EstadoDelComprobante::Enviado->value])
            ->whereRaw('envio_detenido is distinct from ?', [self::NOTA_SIN_ORIGINAL])
            ->where(fn (Builder $pendientes) => $pendientes
                ->whereNotNull('envio_detenido')
                ->orWhere('estado', EstadoDelComprobante::Enviado->value)
                ->orWhereIn('id', Envio::query()->select('comprobante_id'))
                ->orWhereIn('id', ItemDeResumen::query()->select('comprobante_id')->where('condicion', ItemDeResumen::ADICIONAR)
                    ->whereIn('resumen_id', Resumen::query()->select('id')->whereNotNull('envio_detenido'))));
    }
}
