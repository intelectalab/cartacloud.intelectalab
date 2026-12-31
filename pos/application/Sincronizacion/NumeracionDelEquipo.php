<?php

namespace Pos\Application\Sincronizacion;

use Carbon\CarbonImmutable;
use Pos\Domain\Sincronizacion\MotivoDeRechazo;
use Pos\Infrastructure\Dispositivos\Serie;
use Pos\Infrastructure\Sincronizacion\BandejaDeRevision;
use Pos\Infrastructure\Sincronizacion\ComprobanteRecibido;
use Pos\Infrastructure\Sincronizacion\TipoDeRevision;

final readonly class NumeracionDelEquipo
{
    /** @param  array<string, mixed>  $datos */
    public function serie(OperacionDelEquipo $operacion, string $tipo, ?string $modificaTipo, array $datos): Serie
    {
        $serie = Serie::query()->where('caja_id', $operacion->dispositivo->caja_id)->where('emisor', Serie::DEL_EQUIPO)
            ->where('tipo', $tipo)->where('modifica_tipo', $modificaTipo)->where('serie', $datos['serie'])->lockForUpdate()->first()
            ?? throw new OperacionRechazada(MotivoDeRechazo::SerieAjena);
        $emitido = CarbonImmutable::parse($datos['emitido_en']);
        if ($serie->congelada_en !== null && $operacion->enHoraDelServidor($emitido)->greaterThan(CarbonImmutable::parse($serie->congelada_en))) {
            throw new OperacionRechazada(MotivoDeRechazo::SerieCongelada);
        }
        if (ComprobanteRecibido::query()->where('tipo', $serie->tipo)->where('serie', $serie->serie)->where('correlativo', $datos['correlativo'])->exists()) {
            throw new OperacionRechazada(MotivoDeRechazo::CorrelativoRepetido);
        }

        return $serie;
    }

    public function revisar(int $localId, Serie $serie, string $comprobanteId, int $correlativo): void
    {
        $esperado = $serie->ultimo_correlativo_recibido + 1;
        if ($correlativo !== $esperado) {
            BandejaDeRevision::anotar(TipoDeRevision::NumeracionIrregular, $localId, 'comprobante', $comprobanteId, [
                'serie' => $serie->serie, 'esperado' => $esperado, 'recibido' => $correlativo,
            ]);
        }
    }
}
