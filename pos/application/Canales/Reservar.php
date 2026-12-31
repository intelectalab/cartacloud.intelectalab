<?php

namespace Pos\Application\Canales;

use Carbon\CarbonImmutable;
use Core\Audit\Bitacora;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Canales\CupoDeMesas;
use Pos\Domain\Canales\EstadoDeReserva;
use Pos\Domain\Canales\FranjasDeReserva;
use Pos\Infrastructure\Configuracion\Ambiente;
use Pos\Infrastructure\Configuracion\Mesa;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Eventos\Reserva;
use Pos\Infrastructure\Permisos\Local;

final class Reservar
{
    /** @return list<array{ambiente_id: int, nombre: string, horas: list<string>}> */
    public static function horarios(Local $local, string $fecha, int $personas): array
    {
        $franjas = self::franjas($local, $fecha);
        $ambientes = Ambiente::query()->where('local_id', $local->id)->where('activo', true)->orderBy('orden')->orderBy('id')->get();
        $disponibles = [];
        foreach ($ambientes as $ambiente) {
            $mesas = self::mesas($ambiente->id);
            $reservas = self::entre($ambiente->id, CarbonImmutable::parse($fecha, Calendario::ZONA), CarbonImmutable::parse($fecha, Calendario::ZONA)->addDays(2));
            $horas = array_keys(array_filter(
                $franjas,
                fn (CarbonImmutable $inicio): bool => self::cabe($mesas, $reservas, $inicio, self::fin($local, $inicio), $personas),
            ));
            if ($mesas !== []) {
                $disponibles[] = ['ambiente_id' => $ambiente->id, 'nombre' => $ambiente->getAttribute('nombre'), 'horas' => array_map(strval(...), $horas)];
            }
        }

        return $disponibles;
    }

    /** @param  array<string, mixed>  $datos */
    public static function desdeLaWeb(Local $local, array $datos): Reserva
    {
        if ($local->getAttribute('recibe_reservas') !== true) {
            throw ErrorDeCanales::CanalApagado->problema();
        }
        $inicio = self::franjas($local, $datos['fecha'])[$datos['hora']] ?? throw ErrorDeCanales::FueraDeHorario->problema();
        $estado = $local->getAttribute('reserva_confirma_local') === true ? EstadoDeReserva::Pendiente : EstadoDeReserva::Confirmada;

        return self::guardar($local, $inicio, $estado, 'web', $datos);
    }

    /** @param  array<string, mixed>  $datos */
    public static function desdeElPanel(Local $local, array $datos): Reserva
    {
        $inicio = CarbonImmutable::parse("{$datos['fecha']} {$datos['hora']}", Calendario::ZONA);
        if ($inicio->isPast()) {
            throw ErrorDeCanales::FueraDeHorario->problema();
        }

        return self::guardar($local, $inicio, EstadoDeReserva::Confirmada, 'manual', $datos);
    }

    public static function cambiar(int $reservaId, EstadoDeReserva $nuevo, ?string $motivo): Reserva
    {
        return DB::transaction(function () use ($reservaId, $nuevo, $motivo): Reserva {
            $reserva = Reserva::query()->lockForUpdate()->findOrFail($reservaId);
            $actual = EstadoDeReserva::from($reserva->estado);
            if ($reserva->getAttribute('origen') === 'evento' || ! in_array($nuevo, $actual->siguientes(), true)) {
                throw ErrorDeCanales::ReservaNoPermitida->problema(['estado' => $reserva->estado]);
            }
            $reserva->update(['estado' => $nuevo->value, 'motivo' => $motivo]);
            $localId = (int) $reserva->getAttribute('local_id');
            Bitacora::registrar(AccionDeCanales::CambiarReserva, 'reserva', $reserva->id, array_filter([
                'antes' => $actual->value, 'despues' => $nuevo->value, 'motivo' => $motivo,
            ]), $localId);

            return $reserva->refresh();
        });
    }

    /** @param  array<string, mixed>  $datos */
    private static function guardar(Local $local, CarbonImmutable $inicio, EstadoDeReserva $estado, string $origen, array $datos): Reserva
    {
        return DB::transaction(function () use ($local, $inicio, $estado, $origen, $datos): Reserva {
            $ambiente = Ambiente::query()->where('local_id', $local->id)->where('activo', true)->lock('for no key update')->whereKey($datos['ambiente_id'])->first()
                ?? throw ErrorDeCanales::SinCupo->problema();
            $fin = self::fin($local, $inicio);
            if (! self::cabe(self::mesas($ambiente->id), self::entre($ambiente->id, $inicio, $fin), $inicio, $fin, $datos['personas'])) {
                throw ErrorDeCanales::SinCupo->problema();
            }
            $reserva = Reserva::query()->create([
                'local_id' => $local->id, 'ambiente_id' => $ambiente->id, 'nombre' => $datos['nombre'], 'telefono' => $datos['telefono'] ?? null,
                'personas' => $datos['personas'], 'inicio' => self::instante($inicio), 'fin' => self::instante($fin), 'origen' => $origen,
                'estado' => $estado->value, 'nota' => $datos['nota'] ?? null, 'seguimiento' => DireccionPublica::seguimiento(),
            ]);
            Bitacora::registrar(AccionDeCanales::CrearReserva, 'reserva', $reserva->id, ['origen' => $origen, 'personas' => $datos['personas']], $local->id);

            return $reserva->refresh();
        });
    }

    /** @return array<string, CarbonImmutable> */
    private static function franjas(Local $local, string $fecha): array
    {
        $desde = $local->getAttribute('reserva_desde');
        $hasta = $local->getAttribute('reserva_hasta');
        $hoy = CarbonImmutable::now(Calendario::ZONA)->startOfDay();
        $dia = CarbonImmutable::parse($fecha, Calendario::ZONA);
        if (! is_string($desde) || ! is_string($hasta) || $dia->lt($hoy) || $dia->gt($hoy->addDays((int) $local->getAttribute('reserva_dias')))) {
            return [];
        }
        $primera = CarbonImmutable::now(Calendario::ZONA)->addMinutes((int) $local->getAttribute('reserva_antes_min'));
        $franjas = [];
        foreach (FranjasDeReserva::entre($desde, $hasta, (int) $local->getAttribute('reserva_cada_min')) as $hora) {
            $inicio = CarbonImmutable::parse("$fecha $hora", Calendario::ZONA);
            if ($inicio->gte($primera)) {
                $franjas[$hora] = $inicio;
            }
        }

        return $franjas;
    }

    /**
     * @param  list<int>  $mesas
     * @param  Collection<int, Reserva>  $reservas
     */
    private static function cabe(array $mesas, Collection $reservas, CarbonImmutable $inicio, CarbonImmutable $fin, int $personas): bool
    {
        $coinciden = $reservas->filter(fn (Reserva $otra): bool => CarbonImmutable::parse($otra->getAttribute('inicio'))->lt($fin)
            && CarbonImmutable::parse($otra->getAttribute('fin'))->gt($inicio));
        if ($coinciden->contains(fn (Reserva $otra): bool => $otra->getAttribute('origen') === 'evento')) {
            return false;
        }

        return CupoDeMesas::alcanza($mesas, [...array_values($coinciden->map(fn (Reserva $otra): int => (int) $otra->getAttribute('personas'))->all()), $personas]);
    }

    /** @return list<int> */
    private static function mesas(int $ambienteId): array
    {
        return array_values(Mesa::query()->where('ambiente_id', $ambienteId)->where('activa', true)->pluck('capacidad')->map(fn (mixed $una): int => (int) $una)->all());
    }

    /** @return Collection<int, Reserva> */
    private static function entre(int $ambienteId, CarbonImmutable $inicio, CarbonImmutable $fin): Collection
    {
        return Reserva::query()->where('ambiente_id', $ambienteId)->whereIn('estado', EstadoDeReserva::queOcupan())
            ->where('inicio', '<', self::instante($fin))->where('fin', '>', self::instante($inicio))->get();
    }

    private static function fin(Local $local, CarbonImmutable $inicio): CarbonImmutable
    {
        return $inicio->addMinutes((int) $local->getAttribute('reserva_dura_min'));
    }

    private static function instante(CarbonImmutable $momento): string
    {
        return $momento->utc()->format('Y-m-d H:i:sP');
    }
}
