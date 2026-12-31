<?php

namespace Pos\Application\Sincronizacion;

use Carbon\CarbonImmutable;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use DateTimeInterface;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Caja\CajaInvalida;
use Pos\Domain\Calculo\CalculoInvalido;
use Pos\Domain\Costeo\CosteoInvalido;
use Pos\Domain\Sincronizacion\MotivoDeRechazo;
use Pos\Domain\Sincronizacion\TipoDeOperacion;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Dispositivos\Dispositivo;
use Pos\Infrastructure\Permisos\Persona;
use Pos\Infrastructure\Reloj;
use Pos\Infrastructure\Sincronizacion\BandejaDeRevision;
use Pos\Infrastructure\Sincronizacion\OperacionRecibida;
use Pos\Infrastructure\Sincronizacion\Revision;
use Pos\Infrastructure\Sincronizacion\TipoDeRevision;
use Throwable;

final readonly class RecibirOperaciones
{
    private const int MAYOR_DESFASE = 2_147_483_647;

    public function __construct(private Container $contenedor) {}

    /**
     * @param  list<array<string, mixed>>  $operaciones
     * @return list<array<string, mixed>>
     */
    public function recibir(Dispositivo $dispositivo, array $operaciones, DateTimeInterface $horaDelEquipo, ?string $version, ?int $enCola = null): array
    {
        $desfaseMs = $this->anotarContacto($dispositivo, $horaDelEquipo, $version);
        $resultados = [];
        $detenido = false;
        foreach ($operaciones as $original) {
            $operacion = new OperacionDelEquipo($dispositivo, $original, $desfaseMs);
            $resultado = $detenido ? ['resultado' => 'pendiente'] : $this->intentar($operacion);
            $detenido = $resultado['resultado'] === 'pendiente';
            $resultados[] = ['operacion_uuid' => $original['operacion_uuid'], ...$resultado];
        }
        PersonaActual::olvidar();
        if ($enCola !== null) {
            $atendidas = count(array_filter($resultados, fn (array $resultado): bool => $resultado['resultado'] !== 'pendiente'));
            Dispositivo::query()->whereKey($dispositivo->id)->update(['cola_pendiente' => max(0, $enCola - $atendidas), 'cola_informada_en' => Reloj::ahora()]);
        }

        return $resultados;
    }

    private function anotarContacto(Dispositivo $dispositivo, DateTimeInterface $horaDelEquipo, ?string $version): int
    {
        $diferencia = (int) round(CarbonImmutable::now()->diffInMilliseconds($horaDelEquipo));
        $desfaseMs = max(-self::MAYOR_DESFASE, min(self::MAYOR_DESFASE, $diferencia));
        $limite = config()->integer('dispositivos.desfase_maximo_ms');
        DB::transaction(function () use ($dispositivo, $desfaseMs, $version, $limite): void {
            Dispositivo::query()->whereKey($dispositivo->id)->update([
                'ultimo_contacto' => DB::raw('now()'), 'desfase_ms' => $desfaseMs, 'version_app' => $version ?? $dispositivo->version_app,
            ]);
            if (abs($desfaseMs) > $limite && abs($dispositivo->desfase_ms ?? 0) <= $limite) {
                BandejaDeRevision::anotar(TipoDeRevision::RelojDesfasado, $dispositivo->local_id, 'dispositivo', $dispositivo->id, ['desfase_ms' => $desfaseMs]);
            }
        });

        return $desfaseMs;
    }

    /** @return array<string, mixed> */
    private function intentar(OperacionDelEquipo $operacion): array
    {
        try {
            return DB::transaction(function () use ($operacion): array {
                Dispositivo::query()->whereKey($operacion->dispositivo->id)->lockForUpdate()->first();
                PersonaActual::olvidar();

                return $this->repetida($operacion) ?? $this->procesar($operacion);
            });
        } catch (Throwable $error) {
            report($error);

            return ['resultado' => 'pendiente'];
        }
    }

    /** @return array<string, mixed>|null */
    private function repetida(OperacionDelEquipo $operacion): ?array
    {
        $guardada = OperacionRecibida::query()->where('operacion_uuid', $operacion->uuid())->first();
        if ($guardada === null) {
            return null;
        }
        if (! hash_equals($guardada->huella, $operacion->huella())) {
            $this->llevarARevision($operacion, MotivoDeRechazo::OperacionReutilizada, []);

            return self::rechazada(MotivoDeRechazo::OperacionReutilizada);
        }

        return $guardada->resultado === 'aceptada'
            ? ['resultado' => 'repetida', 'respuesta' => (object) $guardada->respuesta]
            : self::rechazada(MotivoDeRechazo::from((string) $guardada->motivo), $guardada->respuesta);
    }

    /** @return array<string, mixed> */
    private function procesar(OperacionDelEquipo $operacion): array
    {
        try {
            $operacion->revisarSobre();
            if ($this->faltaAlguna($operacion)) {
                return ['resultado' => 'pendiente', 'motivo' => MotivoDeRechazo::DependenciaSinLlegar->value];
            }
            $respuesta = $this->guardar($operacion);
        } catch (OperacionRechazada $rechazo) {
            $this->anotar($operacion, 'rechazada', $rechazo->motivo, $rechazo->campos);
            $this->llevarARevision($operacion, $rechazo->motivo, $rechazo->campos);

            return self::rechazada($rechazo->motivo, $rechazo->campos);
        }
        $this->anotar($operacion, 'aceptada', null, $respuesta);

        return ['resultado' => 'aceptada', 'respuesta' => (object) $respuesta];
    }

    private function faltaAlguna(OperacionDelEquipo $operacion): bool
    {
        $necesarias = array_unique($operacion->dependeDe());
        $llegaron = OperacionRecibida::query()->whereIn('operacion_uuid', $necesarias)->pluck('resultado', 'operacion_uuid');
        if ($llegaron->contains('rechazada')) {
            throw new OperacionRechazada(MotivoDeRechazo::DependenciaRechazada);
        }

        return $llegaron->count() < count($necesarias);
    }

    /** @return array<string, mixed> */
    private function guardar(OperacionDelEquipo $operacion): array
    {
        $this->exigirEquipoVigente($operacion);
        $manejador = $this->manejadorDe($operacion->tipo());
        if ($operacion->tipo()->exigeCaja() && $operacion->dispositivo->caja_id === null) {
            throw new OperacionRechazada(MotivoDeRechazo::EquipoSinCaja);
        }
        if (! config()->boolean('dispositivos.recibe_en_solo_lectura')
            && Empresa::query()->whereKey(Tenancy::actual())->value('estado_suscripcion') === 'solo_lectura') {
            throw new OperacionRechazada(MotivoDeRechazo::EmpresaSoloLectura);
        }
        if (Persona::query()->whereKey($operacion->personaId())->doesntExist()) {
            throw new OperacionRechazada(MotivoDeRechazo::PersonaNoValida);
        }
        PersonaActual::fijar($operacion->personaId());

        try {
            return DB::transaction(fn (): array => $manejador->guardar($operacion));
        } catch (CajaInvalida|CalculoInvalido|CosteoInvalido) {
            throw new OperacionRechazada(MotivoDeRechazo::DatosInvalidos);
        } catch (QueryException $error) {
            throw match (true) {
                $error->getCode() === '23505' => new OperacionRechazada(MotivoDeRechazo::YaRegistrado),
                in_array(substr((string) $error->getCode(), 0, 2), ['22', '23'], true) => new OperacionRechazada(MotivoDeRechazo::DatosInvalidos),
                default => $error,
            };
        }
    }

    private function exigirEquipoVigente(OperacionDelEquipo $operacion): void
    {
        $revocadoEn = Dispositivo::query()->whereKey($operacion->dispositivo->id)->first()?->revocado_en;
        $hora = $operacion->hora();
        if ($revocadoEn !== null && $hora !== null && $operacion->enHoraDelServidor($hora)->greaterThan($revocadoEn)) {
            throw new OperacionRechazada(MotivoDeRechazo::DispositivoRevocado);
        }
    }

    private function manejadorDe(TipoDeOperacion $tipo): Manejador
    {
        return $this->contenedor->make(match ($tipo) {
            TipoDeOperacion::RegistrarAutorizacion => GuardarAutorizacion::class,
            TipoDeOperacion::AbrirTurno => GuardarApertura::class,
            TipoDeOperacion::CerrarTurno => GuardarCierre::class,
            TipoDeOperacion::MoverCaja => GuardarMovimientoDeCaja::class,
            TipoDeOperacion::RegistrarVenta => GuardarVenta::class,
            TipoDeOperacion::AnularVenta => GuardarAnulacionDeVenta::class,
            TipoDeOperacion::AnularItem => GuardarAnulacionDeItem::class,
            TipoDeOperacion::EmitirComprobante => GuardarComprobante::class,
            TipoDeOperacion::EmitirNotaDeCredito => GuardarNotaDeCredito::class,
            TipoDeOperacion::AnotarEnBitacora => GuardarAnotacion::class,
            TipoDeOperacion::CambiarAgotado => GuardarAgotado::class,
            TipoDeOperacion::Marcar => GuardarMarcacion::class,
            TipoDeOperacion::RegistrarCliente => GuardarCliente::class,
            TipoDeOperacion::RegistrarMerma => GuardarMermaDeServicio::class,
            TipoDeOperacion::EnviarComanda => GuardarComanda::class,
        });
    }

    /** @param  array<string, mixed>  $respuesta */
    private function anotar(OperacionDelEquipo $operacion, string $resultado, ?MotivoDeRechazo $motivo, array $respuesta): void
    {
        OperacionRecibida::query()->create([
            'operacion_uuid' => $operacion->uuid(), 'dispositivo_id' => $operacion->dispositivo->id, 'tipo' => $operacion->nombreDelTipo(),
            'secuencia_local' => $operacion->secuencia(), 'resultado' => $resultado, 'motivo' => $motivo?->value, 'respuesta' => $respuesta,
            'hora_dispositivo' => ($operacion->hora() ?? CarbonImmutable::now())->utc()->format('Y-m-d H:i:s.uP'), 'huella' => $operacion->huella(),
        ]);
    }

    /** @param  array<string, mixed>  $campos */
    private function llevarARevision(OperacionDelEquipo $operacion, MotivoDeRechazo $motivo, array $campos): void
    {
        $yaEsta = Revision::query()->where('tipo', TipoDeRevision::Rechazo->value)->where('referencia_id', $operacion->uuid())
            ->where('detalle->motivo', $motivo->value)->exists();
        if (! $yaEsta) {
            BandejaDeRevision::anotar(TipoDeRevision::Rechazo, $operacion->dispositivo->local_id, 'operacion', $operacion->uuid(), [
                'motivo' => $motivo->value, 'campos' => $campos, 'dispositivo_id' => $operacion->dispositivo->id, 'operacion' => $operacion->original,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $campos
     * @return array<string, mixed>
     */
    private static function rechazada(MotivoDeRechazo $motivo, array $campos = []): array
    {
        return ['resultado' => 'rechazada', 'motivo' => $motivo->value, 'detalle' => $motivo->detalle(), ...($campos === [] ? [] : ['campos' => $campos])];
    }
}
