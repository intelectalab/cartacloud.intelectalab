<?php

namespace Pos\Application\Comprobantes;

use Core\Audit\Bitacora;
use Core\Auth\PersonaActual;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Comprobantes\EstadoDelComprobante;
use Pos\Infrastructure\Comprobantes\Baja;
use Pos\Infrastructure\Comprobantes\Comprobante;
use Pos\Infrastructure\Comprobantes\ConexionConSunat;
use Pos\Infrastructure\Comprobantes\ItemDeResumen;
use Pos\Infrastructure\Comprobantes\Resumen;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Sincronizacion\BandejaDeRevision;
use Pos\Infrastructure\Sincronizacion\TipoDeRevision;

final readonly class AtenderComprobante
{
    public function pedirBaja(string $comprobanteId, string $motivo): Comprobante
    {
        return DB::transaction(function () use ($comprobanteId, $motivo): Comprobante {
            $comprobante = EmitirEnLinea::bloquear($comprobanteId);
            EmitirEnLinea::exigirQueValga($comprobante);
            if ($comprobante->notas()->exists()) {
                throw ErrorDeComprobantes::ConNotas->problema();
            }
            if (Calendario::hoy() > ConexionConSunat::plazos()->limiteDeBaja($comprobante->fecha())) {
                throw ErrorDeComprobantes::BajaVencida->problema();
            }
            Baja::query()->create(['comprobante_id' => $comprobante->id, 'motivo' => $motivo, 'solicitado_por' => PersonaActual::exigir()]);
            Bitacora::registrar(AccionDeComprobantes::PedirBaja, 'comprobante', $comprobante->id, ['numero' => $comprobante->numero(), 'motivo' => $motivo], $comprobante->local_id);

            return $comprobante;
        });
    }

    public function reintentar(string $comprobanteId): Comprobante
    {
        return DB::transaction(function () use ($comprobanteId): Comprobante {
            $comprobante = EmitirEnLinea::bloquear($comprobanteId);
            $resumen = Resumen::query()->whereIn('estado', ['generado', 'enviado'])->whereNotNull('envio_detenido')
                ->whereIn('id', ItemDeResumen::query()->select('resumen_id')->where('comprobante_id', $comprobante->id))->lockForUpdate()->first();
            if (! FichaDeComprobante::admiteReenvio($comprobante, $comprobante->envio_detenido ?? $resumen?->envio_detenido)) {
                throw ErrorDeComprobantes::NoSeReintenta->problema();
            }
            $resumen === null
                ? Comprobante::query()->whereKey($comprobante->id)->update([
                    'estado' => EstadoDelComprobante::Emitido->value, 'envio_detenido' => null, 'proximo_envio_en' => null,
                    ...$comprobante->envio_detenido === RegistrarRespuesta::SIN_INTENTOS ? [] : ['hash' => null],
                ])
                : Resumen::query()->whereKey($resumen->id)->update(['envio_detenido' => null, 'proximo_envio_en' => null]);
            BandejaDeRevision::resolver(TipoDeRevision::ComprobanteRechazado, 'comprobante', $comprobante->id);
            Bitacora::registrar(AccionDeComprobantes::Reintentar, 'comprobante', $comprobante->id, ['numero' => $comprobante->numero()], $comprobante->local_id);

            return $comprobante->refresh();
        });
    }
}
