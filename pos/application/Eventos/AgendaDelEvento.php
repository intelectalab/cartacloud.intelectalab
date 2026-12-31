<?php

namespace Pos\Application\Eventos;

use Carbon\CarbonImmutable;
use Pos\Infrastructure\Clientes\Cliente;
use Pos\Infrastructure\Configuracion\Ambiente;
use Pos\Infrastructure\Eventos\Cotizacion;
use Pos\Infrastructure\Eventos\Reserva;

final class AgendaDelEvento
{
    private const array QUE_OCUPAN = ['pendiente', 'confirmada', 'llego'];

    public function separar(Cotizacion $cotizacion): void
    {
        $actual = $this->reservaDe($cotizacion);
        if ($cotizacion->ambiente_id === null) {
            $actual?->update(['estado' => 'cancelada']);

            return;
        }
        Ambiente::query()->lockForUpdate()->findOrFail($cotizacion->ambiente_id);
        $inicio = $cotizacion->fecha_evento;
        $fin = $inicio->addHours($cotizacion->duracion_horas);
        $ocupado = Reserva::query()->where('ambiente_id', $cotizacion->ambiente_id)->whereIn('estado', self::QUE_OCUPAN)
            ->when($actual !== null, fn ($reservas) => $reservas->whereKeyNot($actual?->id))
            ->where('inicio', '<', self::instante($fin))->where('fin', '>', self::instante($inicio))->exists();
        if ($ocupado) {
            throw ErrorDeEventos::AmbienteOcupado->problema();
        }
        ($actual ?? new Reserva(['cotizacion_id' => $cotizacion->id, 'origen' => 'evento']))->fill([
            'local_id' => $cotizacion->local_id,
            'ambiente_id' => $cotizacion->ambiente_id,
            'cliente_id' => $cotizacion->cliente_id,
            'nombre' => $cotizacion->cliente_nombre,
            'telefono' => $cotizacion->cliente_id === null ? null : Cliente::query()->whereKey($cotizacion->cliente_id)->value('telefono'),
            'personas' => $cotizacion->personas,
            'inicio' => self::instante($inicio),
            'fin' => self::instante($fin),
            'estado' => 'confirmada',
        ])->save();
    }

    public function mover(Cotizacion $cotizacion): void
    {
        if ($cotizacion->adelantadoCent() > 0) {
            $this->separar($cotizacion);
        }
    }

    public function liberar(Cotizacion $cotizacion): void
    {
        $this->reservaDe($cotizacion)?->update(['estado' => 'cancelada']);
    }

    private function reservaDe(Cotizacion $cotizacion): ?Reserva
    {
        return Reserva::query()->where('cotizacion_id', $cotizacion->id)->whereIn('estado', self::QUE_OCUPAN)->orderBy('id')->first();
    }

    private static function instante(CarbonImmutable $momento): string
    {
        return $momento->utc()->format('Y-m-d H:i:sP');
    }
}
