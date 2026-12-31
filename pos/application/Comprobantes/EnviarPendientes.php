<?php

namespace Pos\Application\Comprobantes;

use Closure;
use Core\Auth\Tenancy\Tenancy;
use Core\Sunat\Documentos\Documento;
use Core\Sunat\Documentos\DocumentoInvalido;
use Core\Sunat\Envio\ClaveSol;
use Core\Sunat\Envio\Constancia;
use Core\Sunat\Envio\FalloDeEnvio;
use Core\Sunat\Envio\MotivoDeFallo;
use Core\Sunat\Envio\ServicioDeSunat;
use Core\Sunat\Firma\Certificado;
use Core\Sunat\Firma\CertificadoInvalido;
use Core\Sunat\Firma\DocumentoFirmado;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Comprobantes\EstadoDelComprobante;
use Pos\Infrastructure\Comprobantes\Archivo;
use Pos\Infrastructure\Comprobantes\Baja;
use Pos\Infrastructure\Comprobantes\Comprobante;
use Pos\Infrastructure\Comprobantes\ConexionConSunat;
use Pos\Infrastructure\Comprobantes\Credencial;
use Pos\Infrastructure\Comprobantes\ItemDeResumen;
use Pos\Infrastructure\Comprobantes\Resumen;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Reloj;

final readonly class EnviarPendientes
{
    public function __construct(private ArmarDocumentos $armar, private PrepararResumenes $resumenes, private RegistrarRespuesta $respuestas) {}

    public function enviar(): int
    {
        $credencial = ConexionConSunat::ambiente() === null ? null : Credencial::vigente();
        if ($credencial === null || $credencial->clave_rechazada_en !== null) {
            return 0;
        }
        $ruc = Empresa::actual()->ruc;
        try {
            $certificado = $credencial->abrir();
            $certificado->exigirUtil($ruc, now()->toDateTimeImmutable());
            $clave = $credencial->claveSol($ruc);
        } catch (CertificadoInvalido|DecryptException $falla) {
            report($falla);

            return 0;
        }

        return $this->recorrer($credencial, $certificado, $clave, app(ServicioDeSunat::class));
    }

    private function recorrer(Credencial $credencial, Certificado $certificado, ClaveSol $clave, ServicioDeSunat $servicio): int
    {
        $this->firmarLosDeResumen($certificado);
        $this->resumenes->preparar();
        $pasos = [
            fn (): ?FalloDeEnvio => $this->siguienteComprobante($certificado, $clave, $servicio),
            fn (): ?FalloDeEnvio => $this->siguienteResumen($certificado, $clave, $servicio),
            fn (): ?FalloDeEnvio => $this->siguienteBaja($certificado, $clave, $servicio),
        ];
        $hechos = 0;
        foreach ($pasos as $paso) {
            while ($hechos < config()->integer('sunat.documentos_por_vuelta')) {
                try {
                    $fallo = $paso();
                } catch (NadaPorEnviar) {
                    break;
                }
                $hechos++;
                if ($fallo?->motivo === MotivoDeFallo::Credenciales) {
                    Credencial::query()->whereKey($credencial->id)->update(['clave_rechazada_en' => Reloj::ahora()]);

                    return $hechos;
                }
                if ($fallo !== null && in_array($fallo->motivo, [MotivoDeFallo::SinConexion, MotivoDeFallo::Tiempo], true)) {
                    return $hechos;
                }
            }
        }

        return $hechos;
    }

    private function firmarLosDeResumen(Certificado $certificado): void
    {
        $porFirmar = Comprobante::query()->where('estado', EstadoDelComprobante::Emitido->value)->whereNull('hash')->whereNull('envio_detenido')
            ->where('serie', 'like', 'B%')->orderBy('emitido_en')->orderBy('id')->limit(config()->integer('sunat.documentos_por_vuelta'))->get();
        foreach ($porFirmar as $comprobante) {
            try {
                $this->documento(['comprobante_id' => $comprobante->id], fn (): Documento => $this->armar->deVenta($comprobante), $certificado, null);
            } catch (DocumentoInvalido $falla) {
                $this->respuestas->detener($comprobante, $falla->motivo->value, $falla->motivo->explicacion());
            }
        }
    }

    private function siguienteComprobante(Certificado $certificado, ClaveSol $clave, ServicioDeSunat $servicio): ?FalloDeEnvio
    {
        $comprobante = self::tomar(Comprobante::query()->where('estado', EstadoDelComprobante::Emitido->value)->where(fn (Builder $filas) => $filas
            ->where('tipo', Comprobante::FACTURA)
            ->orWhereExists(fn ($original) => $original->from('comprobante', 'original')->whereColumn('original.tenant_id', 'comprobante.tenant_id')
                ->whereColumn('original.id', 'comprobante.modifica_id')->where('original.tipo', Comprobante::FACTURA)
                ->whereIn('original.estado', [EstadoDelComprobante::Aceptado->value, EstadoDelComprobante::Observado->value])))
            ->orderBy('emitido_en')->orderBy('id'));
        try {
            $documento = $this->documento(['comprobante_id' => $comprobante->id], fn (): Documento => $this->armar->deVenta($comprobante), $certificado, $comprobante->hash);
        } catch (DocumentoInvalido $falla) {
            $this->respuestas->detener($comprobante, $falla->motivo->value, $falla->motivo->explicacion());

            return null;
        }
        try {
            $constancia = $this->constanciaDe($comprobante, $documento, $clave, $servicio);
        } catch (FalloDeEnvio $fallo) {
            $this->respuestas->falloDeComprobante($comprobante, $fallo);

            return $fallo;
        }
        $this->respuestas->comprobante($comprobante, $constancia);

        return null;
    }

    private function constanciaDe(Comprobante $comprobante, DocumentoFirmado $documento, ClaveSol $clave, ServicioDeSunat $servicio): Constancia
    {
        try {
            $paquete = $servicio->enviar($documento, $clave);
        } catch (FalloDeEnvio $fallo) {
            if ($fallo->motivo !== MotivoDeFallo::YaRegistrado) {
                throw $fallo;
            }
            $paquete = $servicio->buscarConstancia($comprobante->tipo, $comprobante->serie, $comprobante->correlativo, $clave) ?? throw $fallo;
        }
        $constancia = Constancia::leer($paquete);
        self::exigirQueSeaDe($constancia, $comprobante->numero());

        return $constancia;
    }

    private function siguienteResumen(Certificado $certificado, ClaveSol $clave, ServicioDeSunat $servicio): ?FalloDeEnvio
    {
        $resumen = self::tomar(Resumen::query()->whereIn('estado', ['generado', 'enviado'])->orderBy('id'));
        try {
            if ($resumen->ticket_sunat === null) {
                $documento = $this->documento(['resumen_id' => $resumen->id], fn (): Documento => $this->armar->deResumen($resumen), $certificado);
                Resumen::query()->whereKey($resumen->id)->increment('intentos');
                $resumen->intentos++;
                $ticket = $servicio->enviarResumen($documento, $clave);
                DB::transaction(function () use ($resumen, $ticket): void {
                    Resumen::query()->whereKey($resumen->id)->update(['ticket_sunat' => $ticket, 'estado' => 'enviado', 'proximo_envio_en' => self::enUnMomento()]);
                    Comprobante::query()->where('estado', EstadoDelComprobante::Emitido->value)
                        ->whereIn('id', ItemDeResumen::query()->select('comprobante_id')->where('resumen_id', $resumen->id)->where('condicion', ItemDeResumen::ADICIONAR))
                        ->update(['estado' => EstadoDelComprobante::Enviado->value]);
                });

                return null;
            }
            $paquete = $servicio->consultarTicket($resumen->ticket_sunat, $clave);
            if ($paquete === null) {
                Resumen::query()->whereKey($resumen->id)->update(['proximo_envio_en' => self::enUnMomento()]);

                return null;
            }
            $constancia = Constancia::leer($paquete);
            self::exigirQueSeaDe($constancia, $resumen->numero());
        } catch (DocumentoInvalido $falla) {
            report($falla);
            Resumen::query()->whereKey($resumen->id)->update(['envio_detenido' => $falla->motivo->value, 'mensaje' => $falla->motivo->explicacion()]);

            return null;
        } catch (FalloDeEnvio $fallo) {
            $this->respuestas->falloDeResumen($resumen, $fallo);

            return $fallo;
        }
        $this->respuestas->resumen($resumen, $constancia);

        return null;
    }

    private function siguienteBaja(Certificado $certificado, ClaveSol $clave, ServicioDeSunat $servicio): ?FalloDeEnvio
    {
        $baja = self::tomar(Baja::query()->whereIn('estado', ['generada', 'enviada'])->whereNull('resumen_id')->whereIn(
            'comprobante_id',
            Comprobante::query()->select('id')->whereIn('estado', [EstadoDelComprobante::Aceptado->value, EstadoDelComprobante::Observado->value])->where('serie', 'like', 'F%'),
        )->orderBy('id'));
        try {
            if ($baja->ticket_sunat === null) {
                $baja = self::numerar($baja);
                $documento = $this->documento(['baja_id' => $baja->id], fn (): Documento => $this->armar->deBaja($baja), $certificado);
                Baja::query()->whereKey($baja->id)->increment('intentos');
                $baja->intentos++;
                $ticket = $servicio->enviarResumen($documento, $clave);
                Baja::query()->whereKey($baja->id)->update(['ticket_sunat' => $ticket, 'estado' => 'enviada', 'proximo_envio_en' => self::enUnMomento()]);

                return null;
            }
            $paquete = $servicio->consultarTicket($baja->ticket_sunat, $clave);
            if ($paquete === null) {
                Baja::query()->whereKey($baja->id)->update(['proximo_envio_en' => self::enUnMomento()]);

                return null;
            }
            $constancia = Constancia::leer($paquete);
            self::exigirQueSeaDe($constancia, (string) $baja->numero());
        } catch (DocumentoInvalido $falla) {
            report($falla);
            Baja::query()->whereKey($baja->id)->update(['envio_detenido' => $falla->motivo->value, 'mensaje' => $falla->motivo->explicacion()]);

            return null;
        } catch (FalloDeEnvio $fallo) {
            $this->respuestas->falloDeBaja($baja, $fallo);

            return $fallo;
        }
        $this->respuestas->baja($baja, $constancia);

        return null;
    }

    /**
     * @param  array{comprobante_id?: string, resumen_id?: int, baja_id?: int}  $de
     * @param  Closure(): Documento  $armar
     */
    private function documento(array $de, Closure $armar, Certificado $certificado, ?string $resumen = ''): DocumentoFirmado
    {
        $guardado = $resumen === null ? null : Archivo::vigente($de, Archivo::XML);
        if ($guardado !== null) {
            return new DocumentoFirmado($guardado->nombre, $guardado->contenido, (string) $resumen);
        }
        $documento = $armar();
        $firmado = $this->armar->firmar($documento, $certificado);
        DB::transaction(function () use ($de, $firmado): void {
            Archivo::guardar($de, Archivo::XML, $firmado->archivo, $firmado->xml);
            if (isset($de['comprobante_id'])) {
                Comprobante::query()->whereKey($de['comprobante_id'])->update(['hash' => $firmado->resumen]);
            }
        });

        return $firmado;
    }

    /**
     * @template T of Model
     *
     * @param  Builder<T>  $pendientes
     * @return T
     */
    private static function tomar(Builder $pendientes): Model
    {
        return DB::transaction(function () use ($pendientes): Model {
            $siguiente = $pendientes->whereNull('envio_detenido')
                ->where(fn (Builder $filas) => $filas->whereNull('proximo_envio_en')->orWhere('proximo_envio_en', '<=', Reloj::ahora()))
                ->lock('for update skip locked')->first() ?? throw new NadaPorEnviar;
            $siguiente->newQuery()->whereKey($siguiente->getKey())->update(['proximo_envio_en' => Reloj::en(config()->integer('sunat.segundos_de_reserva'))]);

            return $siguiente;
        });
    }

    private static function numerar(Baja $baja): Baja
    {
        if ($baja->generada_el !== null) {
            return $baja;
        }

        return DB::transaction(function () use ($baja): Baja {
            Empresa::query()->whereKey(Tenancy::actual())->lock('for no key update')->firstOrFail();
            $hoy = Calendario::hoy();
            Baja::query()->whereKey($baja->id)->update([
                'generada_el' => $hoy, 'correlativo' => 1 + (int) Baja::query()->where('generada_el', $hoy)->max('correlativo'),
            ]);

            return Baja::query()->findOrFail($baja->id);
        });
    }

    private static function exigirQueSeaDe(Constancia $constancia, string $numero): void
    {
        $sinCeros = fn (string $texto): string => (string) preg_replace('/-0+(?=\d)/', '-', $texto);
        if (! str_ends_with($sinCeros($constancia->documento), $sinCeros($numero))) {
            throw new FalloDeEnvio(MotivoDeFallo::RespuestaInvalida, null, 'SUNAT respondió con la constancia de otro documento.');
        }
    }

    private static function enUnMomento(): string
    {
        return Reloj::en(config()->integer('sunat.segundos_entre_intentos'));
    }
}
