<?php

namespace Core\Notify;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final readonly class Despachar
{
    private const string POR_SALIR = <<<'SQL'
        *, vence_en <= now() as vencido, creado_en < now() - interval '20 hours' as muy_antiguo
        SQL;

    public function __construct(private Transporte $transporte) {}

    public function pendientes(): int
    {
        $enviados = 0;
        foreach (range(1, config()->integer('correo.por_vuelta')) as $_) {
            $envio = self::tomar();
            if ($envio === null) {
                break;
            }
            $enviados += $this->entregar($envio) ? 1 : 0;
        }

        return $enviados;
    }

    private static function tomar(): ?Envio
    {
        return DB::transaction(function (): ?Envio {
            $envio = Envio::query()->selectRaw(self::POR_SALIR)->whereNull('terminado_en')->whereRaw('proximo_intento_en <= now()')
                ->orderBy('proximo_intento_en')->orderBy('id')->limit(1)->lock('for update skip locked')->first();
            if ($envio !== null) {
                Envio::query()->whereKey($envio->id)->update([
                    'estado' => 'enviando', 'en_duda' => true, 'intentos' => DB::raw('intentos + 1'),
                    'proximo_intento_en' => DB::raw("now() + interval '5 minutes'"),
                ]);
            }

            return $envio;
        });
    }

    private function entregar(Envio $envio): bool
    {
        $conexion = Conexion::vigente();
        $datos = $conexion?->datos();
        $mensaje = self::mensaje($envio);
        $sinRepetir = ! $envio->en_duda
            || ($datos?->modo === ModoDeConexion::Api && $conexion->id === $envio->conexion_id && ! $envio->muy_antiguo);
        if (! $sinRepetir) {
            return self::terminar($envio, 'incierto', MotivoDeFallo::SinConfirmar);
        }
        if ($envio->vencido) {
            return self::terminar($envio, $envio->en_duda ? 'incierto' : 'fallido', MotivoDeFallo::Vencido);
        }
        if ($conexion === null || $datos === null || $mensaje === null) {
            return self::terminar($envio, 'fallido', MotivoDeFallo::SinConexion);
        }

        Envio::query()->whereKey($envio->id)->update(['conexion_id' => $conexion->id]);
        $entrega = $this->transporte->enviar($datos, $mensaje, $envio->id);
        if ($entrega->motivo === null) {
            self::terminar($envio, 'enviado', null, $entrega->idDelProveedor);

            return true;
        }

        return self::resolver($envio, $entrega->motivo, $datos->modo);
    }

    private static function resolver(Envio $envio, MotivoDeFallo $motivo, ModoDeConexion $modo): bool
    {
        $enDuda = $motivo === MotivoDeFallo::SinConfirmar || ($envio->en_duda && $motivo->convieneReintentar());
        $espera = config()->array('correo.esperas_en_minutos')[$envio->intentos] ?? null;
        if (! $motivo->convieneReintentar() || ! is_int($espera) || ($enDuda && $modo === ModoDeConexion::Smtp)) {
            return self::terminar($envio, $enDuda ? 'incierto' : 'fallido', $motivo);
        }
        Envio::query()->whereKey($envio->id)->update([
            'estado' => 'pendiente', 'motivo' => $motivo->value, 'en_duda' => $enDuda,
            'proximo_intento_en' => Carbon::now()->addMinutes($espera)->toIso8601String(),
        ]);

        return false;
    }

    private static function terminar(Envio $envio, string $estado, ?MotivoDeFallo $motivo, ?string $idDelProveedor = null): bool
    {
        Envio::query()->whereKey($envio->id)->update([
            'estado' => $estado, 'motivo' => $motivo?->value, 'proveedor_envio_id' => $idDelProveedor,
            'contenido' => null, 'terminado_en' => DB::raw('now()'), 'en_duda' => $estado === 'incierto',
        ]);

        return false;
    }

    private static function mensaje(Envio $envio): ?Mensaje
    {
        try {
            /** @var array{destino: string, asunto: string, parrafos: non-empty-list<string>, boton: string|null, direccion: string|null}|null $contenido */
            $contenido = $envio->contenido;

            return $contenido === null ? null : Mensaje::desde($contenido);
        } catch (DecryptException $falla) {
            report($falla);

            return null;
        }
    }
}
