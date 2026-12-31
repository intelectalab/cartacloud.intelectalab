<?php

namespace Pos\Application\Eventos;

use Carbon\CarbonImmutable;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\PersonaActual;
use Illuminate\Support\Facades\DB;
use Pos\Application\Carta\Maestros;
use Pos\Domain\Eventos\EstadoDeCotizacion;
use Pos\Infrastructure\Eventos\Adelanto;
use Pos\Infrastructure\Eventos\Cotizacion;

final readonly class AvanzarCotizacion
{
    public function __construct(private AdministrarCotizaciones $cotizaciones, private AgendaDelEvento $agenda) {}

    public function cambiarEstado(int $id, EstadoDeCotizacion $nuevo, ?string $motivo, ?int $costoRealCent, ?int $horasReales): Cotizacion
    {
        return DB::transaction(function () use ($id, $nuevo, $motivo, $costoRealCent, $horasReales): Cotizacion {
            $cotizacion = Cotizacion::query()->lockForUpdate()->findOrFail($id);
            $actual = $cotizacion->estadoActual();
            if ($actual === EstadoDeCotizacion::Vencida && $nuevo === EstadoDeCotizacion::Confirmada) {
                throw ErrorDeEventos::Vencida->problema();
            }
            if (! in_array($nuevo, $actual->siguientes(), true)) {
                throw ErrorDeEventos::CambioNoPermitido->problema();
            }
            $propios = match ($nuevo) {
                EstadoDeCotizacion::Enviada => $this->alEnviar($cotizacion),
                EstadoDeCotizacion::Confirmada => $this->alConfirmar($cotizacion),
                EstadoDeCotizacion::Cerrada => $this->alCerrar($cotizacion, $costoRealCent, $horasReales),
                EstadoDeCotizacion::Cancelada => $this->alCancelar($cotizacion, $motivo),
                default => ['enviada_en' => null],
            };
            Cotizacion::query()->whereKey($id)->update(['estado' => $nuevo->value, ...$propios]);
            Maestros::anotar(AccionDeEventos::CambiarEstado, $cotizacion, ['antes' => $actual->value, 'despues' => $nuevo->value]);

            return $cotizacion->refresh();
        });
    }

    public function registrarAdelanto(int $id, int $montoCent, string $forma, ?string $comprobante): Cotizacion
    {
        return DB::transaction(function () use ($id, $montoCent, $forma, $comprobante): Cotizacion {
            $cotizacion = $this->confirmada($id);
            if ($montoCent > AdministrarCotizaciones::saldoCent($cotizacion)) {
                throw ErrorDeEventos::AdelantoExcedido->problema();
            }
            $adelanto = Adelanto::query()->create(['cotizacion_id' => $id, 'monto_cent' => $montoCent, 'forma' => $forma, 'comprobante' => $comprobante, 'registrado_por' => PersonaActual::exigir()]);
            $this->agenda->separar($cotizacion);
            Maestros::anotar(AccionDeEventos::RegistrarAdelanto, $cotizacion, ['adelanto_id' => $adelanto->id, 'monto_cent' => $montoCent, 'forma' => $forma]);

            return $cotizacion;
        });
    }

    public function anularAdelanto(int $id, int $adelantoId, string $motivo): Cotizacion
    {
        return DB::transaction(function () use ($id, $adelantoId, $motivo): Cotizacion {
            $cotizacion = $this->confirmada($id);
            $adelanto = Adelanto::query()->where('cotizacion_id', $id)->findOrFail($adelantoId);
            if ($adelanto->anulado_en === null) {
                Adelanto::query()->whereKey($adelantoId)->update(['anulado_en' => DB::raw('now()'), 'anulado_por' => PersonaActual::exigir(), 'anulado_motivo' => $motivo]);
                if ($cotizacion->adelantadoCent() === 0) {
                    $this->agenda->liberar($cotizacion);
                }
                Maestros::anotar(AccionDeEventos::AnularAdelanto, $cotizacion, ['adelanto_id' => $adelantoId, 'monto_cent' => $adelanto->monto_cent]);
            }

            return $cotizacion;
        });
    }

    /** @return array<string, mixed> */
    private function alEnviar(Cotizacion $cotizacion): array
    {
        $this->cotizaciones->recalcular($cotizacion);
        self::exigirVigente($cotizacion);
        if ($cotizacion->total_cent <= 0) {
            throw ErrorDeEventos::SinContenido->problema();
        }

        return ['enviada_en' => DB::raw('now()')];
    }

    /** @return array<string, mixed> */
    private function alConfirmar(Cotizacion $cotizacion): array
    {
        self::exigirVigente($cotizacion);

        return ['confirmada_en' => DB::raw('now()')];
    }

    /** @return array<string, mixed> */
    private function alCerrar(Cotizacion $cotizacion, ?int $costoRealCent, ?int $horasReales): array
    {
        if ($cotizacion->diaDelEvento() > Cotizacion::hoy()) {
            throw ErrorDeEventos::EventoPendiente->problema();
        }

        return ['cerrada_en' => DB::raw('now()'), 'costo_real_cent' => $costoRealCent, 'horas_personal_reales' => $horasReales];
    }

    /** @return array<string, mixed> */
    private function alCancelar(Cotizacion $cotizacion, ?string $motivo): array
    {
        if ($motivo === null) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['motivo' => 'Escribe por qué se cancela.']);
        }
        $this->agenda->liberar($cotizacion);

        return ['cancelada_en' => DB::raw('now()'), 'cancelada_motivo' => $motivo];
    }

    private static function exigirVigente(Cotizacion $cotizacion): void
    {
        if ($cotizacion->vigente_hasta < Cotizacion::hoy()) {
            throw ErrorDeEventos::Vencida->problema();
        }
        if ($cotizacion->fecha_evento->lessThan(CarbonImmutable::now())) {
            throw ErrorDeEventos::EventoPasado->problema();
        }
    }

    private function confirmada(int $id): Cotizacion
    {
        $cotizacion = Cotizacion::query()->lockForUpdate()->findOrFail($id);

        return $cotizacion->estado === EstadoDeCotizacion::Confirmada->value ? $cotizacion : throw ErrorDeEventos::SinConfirmar->problema();
    }
}
