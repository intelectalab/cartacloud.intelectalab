<?php

namespace Pos\Application\Costeo;

use Closure;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Illuminate\Support\Facades\DB;
use Pos\Application\Permisos\Autoridad;
use Pos\Domain\Calculo\CalculoInvalido;
use Pos\Domain\Costeo\CosteoInvalido;
use Pos\Domain\Costeo\MotivoDeCosteoInvalido;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Pos\Infrastructure\Permisos\Local;

final readonly class Operacion
{
    public function __construct(private AsignacionesGuardadas $asignaciones) {}

    /**
     * @template T
     *
     * @param  Closure(int): T  $accion
     * @return T
     */
    public function enEmpresa(Capacidad $capacidad, Closure $accion): mixed
    {
        return $this->ejecutar($capacidad, null, $accion);
    }

    /**
     * @template T
     *
     * @param  Closure(int): T  $accion
     * @return T
     */
    public function enLocal(Capacidad $capacidad, int $localId, Closure $accion): mixed
    {
        Local::query()->findOrFail($localId);

        return $this->ejecutar($capacidad, $localId, $accion);
    }

    /**
     * @template T
     *
     * @param  Closure(int): T  $accion
     * @return T
     */
    private function ejecutar(Capacidad $capacidad, ?int $localId, Closure $accion): mixed
    {
        $quien = Autoridad::actual($this->asignaciones);
        $quien->exigir($capacidad, $localId);
        try {
            return DB::transaction(fn (): mixed => $accion($quien->personaId));
        } catch (CosteoInvalido|CalculoInvalido $error) {
            throw Problema::de(CodigoDeError::DatosInvalidos, self::campos($error), ['motivo' => $error->motivo->value]);
        }
    }

    /** @return array<string, string> */
    private static function campos(CosteoInvalido|CalculoInvalido $error): array
    {
        return match ($error->motivo) {
            MotivoDeCosteoInvalido::DetalleRequerido => ['detalle' => 'Escribe qué pasó.'],
            MotivoDeCosteoInvalido::CausaRequerida => ['causas' => 'Escribe la causa de cada diferencia.'],
            MotivoDeCosteoInvalido::PreparacionDentroDePreparacion => ['ingredientes' => 'Una preparación no puede llevar otra preparación.'],
            MotivoDeCosteoInvalido::IgvInvalido => ['lineas' => 'El IGV no puede ser mayor que el precio.'],
            default => [],
        };
    }
}
