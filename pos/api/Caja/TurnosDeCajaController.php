<?php

namespace Pos\Api\Caja;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Pos\Api\Periodo;
use Pos\Domain\Caja\EstadoDelTurno;
use Pos\Infrastructure\Caja\ConsultaDeTurnos;
use Pos\Infrastructure\Caja\TurnoDeCaja;

final readonly class TurnosDeCajaController
{
    public function __construct(private ConsultaDeTurnos $turnos) {}

    public function listar(Request $peticion): JsonResponse
    {
        $periodo = Periodo::de($peticion);
        $peticion->validate(['estado' => ['nullable', 'in:abierto,cerrado']]);
        $consulta = $this->turnos->listado()->whereBetween('dia_operativo', [$periodo->desde, $periodo->hasta])
            ->when($periodo->localId !== null, fn (Builder $filas) => $filas->where('local_id', $periodo->localId))
            ->when($peticion->filled('estado'), fn (Builder $filas) => $filas
                ->where('estado', $peticion->string('estado')->value() === 'abierto' ? '=' : '<>', EstadoDelTurno::Abierto->value));

        return Pagina::de($peticion, $consulta, new Orden('turnos', ['abierto_en' => 'desc']), self::presentar(...));
    }

    public function ver(string $turno): JsonResponse
    {
        $guardado = $this->turnos->listado()->findOrFail($turno);

        return new JsonResponse([
            ...self::presentar($guardado),
            'declaraciones' => array_map(fn (array $declaracion): array => [
                ...$declaracion, 'declarado_en' => self::enUtc($declaracion['declarado_en']),
            ], $this->turnos->declaraciones($turno)),
            'movimientos' => array_map(fn (array $movimiento): array => [
                ...$movimiento, 'ocurrido_en' => self::enUtc($movimiento['ocurrido_en']),
            ], $this->turnos->movimientos($turno)),
        ]);
    }

    public function cajas(Request $peticion): JsonResponse
    {
        $cajas = $this->turnos->cajas($peticion->filled('local_id') ? $peticion->integer('local_id') : null);

        return new JsonResponse(['datos' => array_map(fn (array $caja): array => [
            ...$caja, 'abierto_en' => self::enUtc($caja['abierto_en']), 'ultimo_contacto' => self::enUtc($caja['ultimo_contacto']),
            'sin_subir_en' => self::enUtc($caja['sin_subir_en']),
        ], $cajas)]);
    }

    /** @return array<string, mixed> */
    private static function presentar(TurnoDeCaja $turno): array
    {
        return [
            ...$turno->only(['id', 'local_id', 'caja_id', 'local', 'caja', 'dia_operativo', 'abrio', 'cerro', 'autorizo', 'fondo_cent', 'esperado_cent', 'declarado_cent', 'diferencia_cent']),
            'estado' => $turno->estado->value,
            'abierto_en' => self::enUtc($turno->getRawOriginal('abierto_en')),
            'cerrado_en' => self::enUtc($turno->getRawOriginal('cerrado_en')),
        ];
    }

    private static function enUtc(mixed $momento): ?string
    {
        return is_string($momento) ? Carbon::parse($momento)->toIso8601ZuluString() : null;
    }
}
