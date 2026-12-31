<?php

namespace Pos\Application\Comprobantes;

use Core\Sunat\Envio\Constancia;
use Core\Sunat\Envio\FalloDeEnvio;
use Core\Sunat\Envio\MotivoDeFallo;
use Core\Sunat\Envio\ResultadoDeConstancia;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Comprobantes\EstadoDelComprobante;
use Pos\Infrastructure\Comprobantes\Archivo;
use Pos\Infrastructure\Comprobantes\Baja;
use Pos\Infrastructure\Comprobantes\Comprobante;
use Pos\Infrastructure\Comprobantes\ConexionConSunat;
use Pos\Infrastructure\Comprobantes\Envio;
use Pos\Infrastructure\Comprobantes\ItemDeResumen;
use Pos\Infrastructure\Comprobantes\Resumen;
use Pos\Infrastructure\Reloj;
use Pos\Infrastructure\Sincronizacion\BandejaDeRevision;
use Pos\Infrastructure\Sincronizacion\TipoDeRevision;

final readonly class RegistrarRespuesta
{
    public const string SIN_INTENTOS = 'intentos';

    public const string CONTENIDO = 'contenido';

    public const string SIN_CERTEZA = 'sin_certeza';

    public const string ORIGINAL_NO_VALE = 'original_no_vale';

    private const int PRIMER_CODIGO_DE_RECHAZO = 2000;

    public function comprobante(Comprobante $comprobante, Constancia $constancia): void
    {
        DB::transaction(function () use ($comprobante, $constancia): void {
            $this->aplicar($comprobante->id, $constancia);
            Archivo::guardar(['comprobante_id' => $comprobante->id], Archivo::CONSTANCIA, "R-{$comprobante->numero()}", $constancia->xml);
        });
    }

    public function resumen(Resumen $resumen, Constancia $constancia): void
    {
        DB::transaction(function () use ($resumen, $constancia): void {
            $rechazado = $constancia->resultado === ResultadoDeConstancia::Rechazado;
            Archivo::guardar(['resumen_id' => $resumen->id], Archivo::CONSTANCIA, "R-{$resumen->numero()}", $constancia->xml);
            if ($rechazado && self::pudoLlegarAntes($resumen)) {
                $this->dejarSinCerteza($resumen, $constancia->codigo, self::texto($constancia));

                return;
            }
            Resumen::query()->whereKey($resumen->id)->update([
                'estado' => $rechazado ? 'rechazado' : 'aceptado', 'codigo_sunat' => $constancia->codigo, 'mensaje' => self::texto($constancia), 'envio_detenido' => null,
            ]);
            foreach (ItemDeResumen::query()->where('resumen_id', $resumen->id)->get() as $item) {
                $item->condicion === ItemDeResumen::ANULAR
                    ? $this->cerrarBaja(Baja::query()->where('resumen_id', $resumen->id)->where('comprobante_id', $item->comprobante_id)->firstOrFail(), $constancia)
                    : $this->aplicar($item->comprobante_id, $constancia);
            }
        });
    }

    public function baja(Baja $baja, Constancia $constancia): void
    {
        DB::transaction(function () use ($baja, $constancia): void {
            Archivo::guardar(['baja_id' => $baja->id], Archivo::CONSTANCIA, "R-{$baja->numero()}", $constancia->xml);
            if ($constancia->resultado === ResultadoDeConstancia::Rechazado && self::pudoLlegarAntes($baja)) {
                $this->dejarSinCerteza($baja, $constancia->codigo, self::texto($constancia));

                return;
            }
            $this->cerrarBaja($baja, $constancia);
        });
    }

    public function falloDeComprobante(Comprobante $comprobante, FalloDeEnvio $fallo): void
    {
        DB::transaction(function () use ($comprobante, $fallo): void {
            $rechazo = self::esRechazo($fallo);
            $mensaje = $fallo->mensaje !== '' ? $fallo->mensaje : $fallo->motivo->explicacion();
            $intentos = Envio::anotar($comprobante->id, $rechazo ? Envio::RECHAZADO : self::clase($fallo), $fallo->codigo, $mensaje);
            if ($rechazo) {
                $this->rechazar($comprobante->id, $fallo->codigo, $mensaje);

                return;
            }
            if ($fallo->motivo === MotivoDeFallo::ContenidoRechazado) {
                $this->detener($comprobante, self::CONTENIDO, $mensaje, $fallo->codigo);

                return;
            }
            $plazos = ConexionConSunat::plazos();
            if ($plazos->seAgoto($intentos)) {
                $this->detener($comprobante, self::SIN_INTENTOS, $mensaje, $fallo->codigo);

                return;
            }
            Comprobante::query()->whereKey($comprobante->id)->update(['proximo_envio_en' => Reloj::en($plazos->esperaTras($intentos))]);
        });
    }

    public function falloDeResumen(Resumen $resumen, FalloDeEnvio $fallo): void
    {
        DB::transaction(function () use ($resumen, $fallo): void {
            $mensaje = $fallo->mensaje !== '' ? $fallo->mensaje : $fallo->motivo->explicacion();
            $rechazo = $fallo->motivo === MotivoDeFallo::ContenidoRechazado;
            if ($rechazo && self::pudoLlegarAntes($resumen)) {
                $this->dejarSinCerteza($resumen, $fallo->codigo, $mensaje);

                return;
            }
            foreach (ItemDeResumen::query()->where('resumen_id', $resumen->id)->pluck('condicion', 'comprobante_id') as $comprobanteId => $condicion) {
                Envio::anotar((string) $comprobanteId, $rechazo ? Envio::RECHAZADO : self::clase($fallo), $fallo->codigo, $mensaje);
                if ($rechazo && $condicion === ItemDeResumen::ADICIONAR) {
                    $this->rechazar((string) $comprobanteId, $fallo->codigo, $mensaje);
                }
            }
            if ($rechazo) {
                Baja::query()->where('resumen_id', $resumen->id)->update(['estado' => 'rechazada', 'codigo_sunat' => $fallo->codigo, 'mensaje' => $mensaje]);
            }
            Resumen::query()->whereKey($resumen->id)->update([
                'codigo_sunat' => $fallo->codigo, 'mensaje' => $mensaje, ...$rechazo ? ['estado' => 'rechazado'] : self::siguiente($resumen->intentos, $fallo, $resumen->ticket_sunat),
            ]);
        });
    }

    public function falloDeBaja(Baja $baja, FalloDeEnvio $fallo): void
    {
        DB::transaction(function () use ($baja, $fallo): void {
            $mensaje = $fallo->mensaje !== '' ? $fallo->mensaje : $fallo->motivo->explicacion();
            $rechazo = $fallo->motivo === MotivoDeFallo::ContenidoRechazado;
            if ($rechazo && self::pudoLlegarAntes($baja)) {
                $this->dejarSinCerteza($baja, $fallo->codigo, $mensaje);

                return;
            }
            Envio::anotar($baja->comprobante_id, $rechazo ? Envio::RECHAZADO : self::clase($fallo), $fallo->codigo, $mensaje);
            Baja::query()->whereKey($baja->id)->update([
                'codigo_sunat' => $fallo->codigo, 'mensaje' => $mensaje, ...$rechazo ? ['estado' => 'rechazada'] : self::siguiente($baja->intentos, $fallo, $baja->ticket_sunat),
            ]);
        });
    }

    public function detener(Comprobante $comprobante, string $motivo, string $mensaje, ?string $codigo = null): void
    {
        Comprobante::query()->whereKey($comprobante->id)->update(['envio_detenido' => $motivo, 'proximo_envio_en' => null]);
        $this->avisar($comprobante, $codigo, $mensaje);
    }

    private function dejarSinCerteza(Resumen|Baja $envio, ?string $codigo, string $mensaje): void
    {
        $envio->newQuery()->whereKey($envio->id)->update(['envio_detenido' => self::SIN_CERTEZA, 'codigo_sunat' => $codigo, 'mensaje' => $mensaje]);
        $comprobanteId = $envio instanceof Baja ? $envio->comprobante_id : ItemDeResumen::query()->where('resumen_id', $envio->id)->orderBy('comprobante_id')->value('comprobante_id');
        $this->avisar(Comprobante::query()->findOrFail((string) $comprobanteId), $codigo, $mensaje);
    }

    private function aplicar(string $comprobanteId, Constancia $constancia): void
    {
        Envio::anotar($comprobanteId, $constancia->resultado->value, $constancia->codigo, self::texto($constancia));
        if ($constancia->resultado === ResultadoDeConstancia::Rechazado) {
            $this->rechazar($comprobanteId, $constancia->codigo, self::texto($constancia));

            return;
        }
        Comprobante::query()->whereKey($comprobanteId)->whereIn('estado', [EstadoDelComprobante::Emitido->value, EstadoDelComprobante::Enviado->value])
            ->update(['estado' => $constancia->resultado->value, 'envio_detenido' => null, 'proximo_envio_en' => null]);
        BandejaDeRevision::resolver(TipoDeRevision::ComprobanteRechazado, 'comprobante', $comprobanteId);
    }

    private function rechazar(string $comprobanteId, ?string $codigo, string $mensaje): void
    {
        $comprobante = Comprobante::query()->findOrFail($comprobanteId);
        Comprobante::query()->whereKey($comprobanteId)->update(['estado' => EstadoDelComprobante::Rechazado->value, 'envio_detenido' => null, 'proximo_envio_en' => null]);
        $this->avisar($comprobante, $codigo, $mensaje);
        Baja::query()->where('comprobante_id', $comprobanteId)->where('estado', 'generada')
            ->update(['estado' => 'rechazada', 'mensaje' => 'El comprobante fue rechazado: ya no hace falta darlo de baja.']);
        if ($comprobante->tipo === Comprobante::FACTURA) {
            $comprobante->notas()->where('estado', EstadoDelComprobante::Emitido->value)->update(['envio_detenido' => self::ORIGINAL_NO_VALE]);
        }
    }

    private function cerrarBaja(Baja $baja, Constancia $constancia): void
    {
        $rechazada = $constancia->resultado === ResultadoDeConstancia::Rechazado;
        Envio::anotar($baja->comprobante_id, $constancia->resultado->value, $constancia->codigo, self::texto($constancia));
        Baja::query()->whereKey($baja->id)->update([
            'estado' => $rechazada ? 'rechazada' : 'aceptada', 'codigo_sunat' => $constancia->codigo, 'mensaje' => self::texto($constancia), 'envio_detenido' => null,
        ]);
        if (! $rechazada) {
            Comprobante::query()->whereKey($baja->comprobante_id)->update(['estado' => EstadoDelComprobante::Baja->value]);
        }
    }

    private function avisar(Comprobante $comprobante, ?string $codigo, string $mensaje): void
    {
        BandejaDeRevision::resolver(TipoDeRevision::ComprobanteRechazado, 'comprobante', $comprobante->id);
        BandejaDeRevision::anotar(TipoDeRevision::ComprobanteRechazado, $comprobante->local_id, 'comprobante', $comprobante->id, [
            'numero' => $comprobante->numero(), 'codigo_sunat' => $codigo, 'mensaje' => $mensaje,
        ]);
    }

    /** @return array<string, string|null> */
    private static function siguiente(int $intentos, FalloDeEnvio $fallo, ?string $ticket): array
    {
        $plazos = ConexionConSunat::plazos();

        return [
            'proximo_envio_en' => Reloj::en($plazos->esperaTras($intentos)),
            ...$plazos->seAgoto($intentos) ? ['envio_detenido' => self::SIN_INTENTOS] : [],
            ...$ticket !== null && $fallo->motivo === MotivoDeFallo::TicketDesconocido ? ['ticket_sunat' => null] : [],
        ];
    }

    private static function pudoLlegarAntes(Resumen|Baja $envio): bool
    {
        return $envio->intentos > 1;
    }

    private static function esRechazo(FalloDeEnvio $fallo): bool
    {
        return $fallo->motivo === MotivoDeFallo::ContenidoRechazado && (int) $fallo->codigo >= self::PRIMER_CODIGO_DE_RECHAZO;
    }

    private static function clase(FalloDeEnvio $fallo): string
    {
        return in_array($fallo->motivo, [MotivoDeFallo::SinConexion, MotivoDeFallo::Tiempo], true) ? Envio::ERROR_DE_RED : Envio::ERROR_DE_SUNAT;
    }

    private static function texto(Constancia $constancia): string
    {
        return implode(' · ', array_filter([$constancia->mensaje, ...$constancia->observaciones], fn (string $texto): bool => $texto !== ''));
    }
}
