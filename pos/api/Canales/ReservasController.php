<?php

namespace Pos\Api\Canales;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Pos\Api\Busqueda;
use Pos\Api\EnUtc;
use Pos\Api\Rangos;
use Pos\Application\Canales\Reservar;
use Pos\Domain\Canales\EstadoDeReserva;
use Pos\Infrastructure\Configuracion\Ambiente;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Eventos\Reserva;
use Pos\Infrastructure\Permisos\Local;

final class ReservasController
{
    public function listar(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'fecha' => ['nullable', 'date_format:Y-m-d'], 'estado' => ['nullable', Rule::enum(EstadoDeReserva::class)], 'ambiente_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
        ]);
        Fechas::revisar($peticion);
        $consulta = Reserva::query()->where('local_id', $peticion->integer('local_id'));
        Rangos::iguales($peticion, $consulta, ['estado', 'ambiente_id']);
        $dia = $peticion->string('fecha')->value();
        $desde = $peticion->string('desde')->value();
        $hasta = $peticion->string('hasta')->value();
        if ($dia !== '') {
            $consulta->whereRaw("(inicio at time zone '".Calendario::ZONA."')::date = ?", [$dia]);
        }
        if ($desde !== '') {
            $consulta->whereRaw("(greatest(inicio, fin - interval '1 second') at time zone '".Calendario::ZONA."')::date >= ?", [$desde]);
        }
        if ($hasta !== '') {
            $consulta->whereRaw("(inicio at time zone '".Calendario::ZONA."')::date <= ?", [$hasta]);
        }
        if ($dia.$desde.$hasta === '') {
            $consulta->whereRaw("inicio >= date_trunc('day', now() at time zone '".Calendario::ZONA."') at time zone '".Calendario::ZONA."'");
        }
        Busqueda::aplicar($peticion, $consulta, ['nombre', 'telefono']);
        $ambientes = Ambiente::query()->where('local_id', $peticion->integer('local_id'))->pluck('nombre', 'id')->all();

        return Pagina::de($peticion, $consulta, new Orden('reservas', ['inicio' => 'asc']), fn (Reserva $una): array => self::presentar($una, $ambientes));
    }

    public function ver(int $reserva): JsonResponse
    {
        return self::completa(Reserva::query()->findOrFail($reserva));
    }

    public function horarios(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate(['fecha' => ['nullable', 'date_format:Y-m-d'], 'personas' => ['nullable', 'regex:/^[1-9][0-9]?$/']]);

        return new JsonResponse(['ambientes' => Reservar::horarios(
            Local::query()->findOrFail($peticion->integer('local_id')), $datos['fecha'] ?? Calendario::hoy(), (int) ($datos['personas'] ?? 2),
        )]);
    }

    public function crear(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate([
            'local_id' => ['required', 'integer:strict'],
            'ambiente_id' => ['required', 'integer:strict'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'hora' => ['required', 'date_format:H:i'],
            'personas' => ['required', 'integer:strict', 'min:1', 'max:100'],
            'nombre' => ['required', 'string', 'max:80'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'nota' => ['nullable', 'string', 'max:200'],
        ]);

        return self::completa(Reservar::desdeElPanel(Local::query()->findOrFail($peticion->integer('local_id')), $datos), 201);
    }

    public function cambiarEstado(Request $peticion, int $reserva): JsonResponse
    {
        $peticion->validate([
            'estado' => ['required', 'in:confirmada,llego,no_llego,cancelada'],
            'motivo' => ['nullable', 'required_if:estado,cancelada', 'string', 'max:200'],
        ]);

        return self::completa(Reservar::cambiar($reserva, EstadoDeReserva::from($peticion->string('estado')->value()), $peticion->string('motivo')->value() ?: null));
    }

    private static function completa(Reserva $reserva, int $estado = 200): JsonResponse
    {
        return new JsonResponse(self::presentar($reserva, Ambiente::query()->whereKey($reserva->ambiente_id)->pluck('nombre', 'id')->all()), $estado);
    }

    /**
     * @param  array<int, string>  $ambientes
     * @return array<string, mixed>
     */
    private static function presentar(Reserva $reserva, array $ambientes): array
    {
        $seguimiento = $reserva->getAttribute('seguimiento');
        $esEvento = $reserva->getAttribute('origen') === 'evento';

        return [
            ...$reserva->only(['id', 'local_id', 'ambiente_id', 'cotizacion_id', 'nombre', 'telefono', 'personas', 'origen', 'estado', 'nota', 'motivo']),
            'ambiente' => $ambientes[$reserva->ambiente_id ?? 0] ?? null,
            'inicio' => EnUtc::de($reserva->getAttribute('inicio')), 'fin' => EnUtc::de($reserva->getAttribute('fin')),
            'puede_pasar_a' => $esEvento ? [] : array_column(EstadoDeReserva::from($reserva->estado)->siguientes(), 'value'),
            'enlace' => $seguimiento === null ? null : config()->string('canales.direccion_publica')."/reserva/$seguimiento",
        ];
    }
}
