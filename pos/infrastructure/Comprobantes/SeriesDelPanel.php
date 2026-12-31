<?php

namespace Pos\Infrastructure\Comprobantes;

use Core\Auth\Tenancy\Tenancy;
use DateTimeImmutable;
use Pos\Domain\Comprobantes\NumeracionDeSeries;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Dispositivos\Serie;
use Pos\Infrastructure\Reloj;

final class SeriesDelPanel
{
    /** @return array{Serie, int} */
    public static function siguiente(int $cajaId, string $tipo, ?string $modificaTipo, string $emitidoEn): array
    {
        Empresa::query()->whereKey(Tenancy::actual())->lock('for no key update')->firstOrFail();
        $serie = Serie::query()->where('caja_id', $cajaId)->where('tipo', $tipo)->where('modifica_tipo', $modificaTipo)
            ->where('emisor', Serie::DEL_PANEL)->where('estado', 'activa')->lockForUpdate()->first();
        if ($serie !== null && self::retrocede($serie, $emitidoEn)) {
            Serie::query()->whereKey($serie->id)->update(['estado' => 'congelada', 'congelada_en' => Reloj::ahora(), 'congelada_motivo' => 'Siguió un comprobante con fecha anterior']);
            $serie = null;
        }
        $serie ??= self::crear($cajaId, $tipo, $modificaTipo);
        $correlativo = $serie->ultimo_correlativo_recibido + 1;
        Serie::query()->whereKey($serie->id)->update(['ultimo_correlativo_recibido' => $correlativo]);

        return [$serie, $correlativo];
    }

    private static function crear(int $cajaId, string $tipo, ?string $modificaTipo): Serie
    {
        $prefijo = $modificaTipo === null ? config()->string("sunat.series_del_panel.$tipo") : config()->string("sunat.series_de_notas_del_panel.$modificaTipo");
        $usadas = array_values(Serie::query()->where('tipo', $tipo)->pluck('serie')->all());

        return Serie::query()->create([
            'caja_id' => $cajaId, 'tipo' => $tipo, 'serie' => NumeracionDeSeries::siguienteCon($prefijo, $usadas),
            'modifica_tipo' => $modificaTipo, 'emisor' => Serie::DEL_PANEL, 'ultimo_correlativo_recibido' => 0, 'estado' => 'activa',
        ]);
    }

    private static function retrocede(Serie $serie, string $emitidoEn): bool
    {
        $ultimo = Comprobante::query()->where('serie_id', $serie->id)->max('emitido_en');

        return is_string($ultimo) && new DateTimeImmutable($emitidoEn) < new DateTimeImmutable($ultimo);
    }
}
