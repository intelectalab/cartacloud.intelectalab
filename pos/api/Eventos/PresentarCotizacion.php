<?php

namespace Pos\Api\Eventos;

use Core\Auth\PersonaActual;
use Pos\Application\Eventos\AdministrarCotizaciones;
use Pos\Domain\Calculo\Redondeo;
use Pos\Domain\Costeo\Costo;
use Pos\Domain\Costeo\Margen;
use Pos\Domain\Eventos\CalculadoraDeCotizacion;
use Pos\Domain\Eventos\EstadoDeCotizacion;
use Pos\Domain\Eventos\LineaCotizada;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Eventos\Adelanto;
use Pos\Infrastructure\Eventos\CargoDeCotizacion;
use Pos\Infrastructure\Eventos\Cotizacion;
use Pos\Infrastructure\Eventos\LineaDeCotizacion;
use Pos\Infrastructure\Eventos\ResumenDeEventos;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;

final readonly class PresentarCotizacion
{
    public function __construct(private AsignacionesGuardadas $asignaciones) {}

    public function veCostos(?int $localId): bool
    {
        return $this->asignaciones->permisosDe(PersonaActual::exigir())->tiene(Capacidad::RecetaVerCosto, $localId);
    }

    public function administraClientes(): bool
    {
        return $this->asignaciones->permisosDe(PersonaActual::exigir())->tiene(Capacidad::ConfiguracionEditar, null);
    }

    /** @return array<string, mixed> */
    public function fila(Cotizacion $cotizacion): array
    {
        $estado = $cotizacion->estadoActual();
        $yaFue = $cotizacion->diaDelEvento() <= Cotizacion::hoy();

        return [
            'id' => $cotizacion->id,
            'local_id' => $cotizacion->local_id,
            'codigo' => $cotizacion->codigo,
            'cliente_id' => $cotizacion->cliente_id,
            'cliente_nombre' => $cotizacion->cliente_nombre,
            'tipo_evento' => $cotizacion->tipo_evento,
            'personas' => $cotizacion->personas,
            'fecha_evento' => $cotizacion->fecha_evento->toIso8601String(),
            'duracion_horas' => $cotizacion->duracion_horas,
            'ambiente_id' => $cotizacion->ambiente_id,
            'vigente_hasta' => $cotizacion->vigente_hasta,
            'horas_personal_proyectadas' => $cotizacion->horas_personal_proyectadas,
            'total_cent' => $cotizacion->total_cent,
            'por_persona_cent' => Redondeo::dividir($cotizacion->total_cent, $cotizacion->personas),
            'estado' => $estado->value,
            'puede_pasar_a' => array_values(array_filter(array_column($estado->siguientes(), 'value'), fn (string $uno): bool => $yaFue || $uno !== EstadoDeCotizacion::Cerrada->value)),
            'creada_en' => $cotizacion->creada_en->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function enLista(Cotizacion $cotizacion, bool $veCostos): array
    {
        $completo = $veCostos && ! (bool) $cotizacion->getAttribute('sin_costo');
        $cotizado = $completo ? ResumenDeEventos::margen($cotizacion->valor_venta_cent, $cotizacion->costo_proyectado_cent) : null;
        $real = $veCostos ? ResumenDeEventos::margen($cotizacion->valor_venta_cent, $cotizacion->costo_real_cent) : null;

        return [...$this->fila($cotizacion), 'margen_cotizado_bp' => $cotizado, 'margen_real_bp' => $real];
    }

    /** @return array<string, mixed> */
    public function completa(Cotizacion $cotizacion): array
    {
        $veCostos = $this->veCostos($cotizacion->local_id);
        $lineas = $cotizacion->lineas()->get();
        $sinCosto = $lineas->where('sin_costo', true)->count();

        return [
            ...$this->fila($cotizacion),
            'cancelada_motivo' => $cotizacion->cancelada_motivo,
            'horas_personal_reales' => $cotizacion->horas_personal_reales,
            'lineas' => $lineas->map(fn (LineaDeCotizacion $una): array => [
                ...self::linea($una),
                'costo_unit_mc' => $veCostos && ! $una->sin_costo ? $una->costo_unit_mc : null,
            ])->all(),
            'cargos' => $cotizacion->cargos()->get()->map(fn (CargoDeCotizacion $uno): array => [
                ...self::cargo($uno),
                'costo_cent' => $veCostos ? $uno->costo_cent : null,
            ])->all(),
            'adelantos' => $cotizacion->adelantos()->get()->map(self::adelanto(...))->all(),
            'adelantado_cent' => $cotizacion->adelantadoCent(),
            'saldo_cent' => AdministrarCotizaciones::saldoCent($cotizacion),
            'costos' => $veCostos ? self::costos($cotizacion, $sinCosto) : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function linea(LineaDeCotizacion $linea): array
    {
        return [
            'id' => $linea->id,
            'producto_id' => $linea->producto_id,
            'descripcion' => $linea->descripcion,
            'cantidad_mil' => $linea->cantidad_mil,
            'precio_unit_cent' => $linea->precio_unit_cent,
            'total_cent' => CalculadoraDeCotizacion::importe(new LineaCotizada($linea->precio_unit_cent, $linea->cantidad_mil, $linea->afectacion_igv, null), null)->totalCent,
        ];
    }

    /** @return array<string, mixed> */
    public static function cargo(CargoDeCotizacion $cargo): array
    {
        return ['id' => $cargo->id, 'concepto' => $cargo->concepto, 'descripcion' => $cargo->descripcion, 'monto_cent' => $cargo->monto_cent];
    }

    /** @return array<string, mixed> */
    private static function adelanto(Adelanto $adelanto): array
    {
        return [
            'id' => $adelanto->id,
            'monto_cent' => $adelanto->monto_cent,
            'forma' => $adelanto->forma,
            'comprobante' => $adelanto->comprobante,
            'registrado_en' => $adelanto->registrado_en->toIso8601String(),
            'anulado' => $adelanto->anulado_en !== null,
        ];
    }

    /** @return array<string, mixed> */
    private static function costos(Cotizacion $cotizacion, int $sinCosto): array
    {
        $margen = fn (?int $costoCent): ?Margen => $costoCent === null || $cotizacion->valor_venta_cent === null
            ? null
            : Margen::calcular($cotizacion->valor_venta_cent, $costoCent * Costo::MILESIMOS_POR_CENTIMO);
        $previsto = $sinCosto === 0 ? $margen($cotizacion->costo_proyectado_cent) : null;
        $real = $margen($cotizacion->costo_real_cent);

        return [
            'platos_sin_costo' => $sinCosto,
            'proyectado_cent' => $cotizacion->costo_proyectado_cent,
            'ganancia_proyectada_cent' => $previsto?->contribucionCent,
            'margen_proyectado_bp' => $previsto?->margenBp,
            'real_cent' => $cotizacion->costo_real_cent,
            'ganancia_real_cent' => $real?->contribucionCent,
            'margen_real_bp' => $real?->margenBp,
        ];
    }
}
