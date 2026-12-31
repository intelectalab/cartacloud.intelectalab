<?php

namespace Pos\Api\Reportes;

use Carbon\CarbonImmutable;
use Core\Auth\PersonaActual;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Pos\Application\Reportes\AvisosDeGestion;
use Pos\Application\Reportes\PesoLaboral;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Reportes\CanalDeVenta;
use Pos\Domain\Reportes\Proporcion;
use Pos\Domain\Reportes\TotalesDeVenta;
use Pos\Infrastructure\Caja\TurnoDeCaja;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Permisos\Persona;
use Pos\Infrastructure\Reportes\AnulacionesDelPeriodo;
use Pos\Infrastructure\Reportes\AvisosVigentes;
use Pos\Infrastructure\Reportes\CobrosDelPeriodo;
use Pos\Infrastructure\Reportes\ComparacionDeLocales;
use Pos\Infrastructure\Reportes\ImpactoDelSistema;
use Pos\Infrastructure\Reportes\Periodo;
use Pos\Infrastructure\Reportes\PlatosVendidos;
use Pos\Infrastructure\Reportes\VentasDelPeriodo;

final readonly class ReportesController
{
    private const string AVISO = 'Una desviación es una pregunta, no una acusación.';

    private const int PLATOS_DEL_RESUMEN = 6;

    public function __construct(private AsignacionesGuardadas $asignaciones, private AvisosDeGestion $gestion) {}

    public function resumen(Request $peticion): JsonResponse
    {
        $periodo = PeriodoPedido::de($peticion);
        $ventas = VentasDelPeriodo::de($periodo);
        $total = $ventas->total();
        $veCostos = $this->veCostos($periodo->localId);
        $local = $periodo->localId === null ? null : Local::query()->findOrFail($periodo->localId);

        return new JsonResponse([
            'venta_neta_cent' => $total->ventaNetaCent,
            'cuentas' => $total->cuentas,
            'anterior' => self::anterior($periodo),
            've_costos' => $veCostos,
            'costo_insumos_bp' => $veCostos ? $total->costoDeInsumosBp : null,
            'venta_sin_costo_cent' => $veCostos ? $total->ventaSinCostoCent : null,
            'meta_insumos_bp' => $local?->getAttribute('meta_insumos_bp'),
            'costo_laboral_bp' => $veCostos ? PesoLaboral::enPuntosBasicos($periodo, $total->ventaNetaCent) : null,
            'meta_laboral_bp' => $local?->getAttribute('meta_laboral_bp'),
            'cajas_abiertas' => TurnoDeCaja::query()->where('estado', 'abierto')
                ->when($local !== null, fn ($turnos) => $turnos->where('local_id', $periodo->localId))->count(),
            'por_hora' => self::porHora($ventas, $periodo),
            'platos' => $veCostos ? self::losQueMasDejan(PlatosVendidos::de($periodo)) : null,
        ]);
    }

    public function ventas(Request $peticion): JsonResponse
    {
        $periodo = PeriodoPedido::de($peticion);
        $ventas = VentasDelPeriodo::de($periodo);
        $total = $ventas->total();
        $personas = $ventas->por('persona');
        $nombres = Persona::query()->findMany($personas->keys()->reject('')->all())->pluck('nombre', 'id');

        return new JsonResponse([
            'venta_neta_cent' => $total->ventaNetaCent,
            'cuentas' => $total->cuentas,
            'ticket_promedio_cent' => $total->ticketCent,
            'items_por_cuenta_mil' => $total->itemsPorCuentaMil,
            'recargo_cent' => $total->recargoCent,
            'anterior' => self::anterior($periodo),
            'promedio_por_dia_cent' => self::promedioPorDia($ventas),
            'por_dia' => self::porDia($ventas),
            'por_hora' => self::porHora($ventas, $periodo),
            'por_canal' => self::deMayorAMenor($ventas->por('canal'), fn (int|string $canal): array => [
                'canal' => $canal, 'nombre' => CanalDeVenta::from((string) $canal)->nombre(),
            ]),
            'por_persona' => self::deMayorAMenor($personas, fn (int|string $id): array => [
                'usuario_id' => $id === '' ? null : (int) $id, 'nombre' => $nombres->get((int) $id, 'Sin persona asignada'),
            ]),
            'por_plato' => PlatosVendidos::de($periodo)->map(fn (array $plato): array => [
                'producto_id' => $plato['producto_id'],
                'nombre' => $plato['nombre'],
                'unidades_mil' => $plato['totales']->unidadesMil,
                'venta_neta_cent' => $plato['totales']->ventaNetaCent,
            ])->all(),
        ]);
    }

    public function formasDePago(Request $peticion): JsonResponse
    {
        $cobros = CobrosDelPeriodo::de(PeriodoPedido::de($peticion));

        return new JsonResponse([
            'cobrado_cent' => $cobros->cobradoCent,
            'propina_cent' => $cobros->propinaCent,
            'cortesia_cent' => $cobros->cortesiaCent,
            'datos' => $cobros->formas,
        ]);
    }

    public function anulaciones(Request $peticion): JsonResponse
    {
        return new JsonResponse(['aviso' => self::AVISO, ...AnulacionesDelPeriodo::porPersona(PeriodoPedido::de($peticion))]);
    }

    public function causasDeAnulacion(Request $peticion): JsonResponse
    {
        $periodo = PeriodoPedido::de($peticion);

        return new JsonResponse(AnulacionesDelPeriodo::resumen($periodo, $this->veCostos($periodo->localId)));
    }

    public function red(Request $peticion): JsonResponse
    {
        $periodo = PeriodoPedido::de($peticion);

        $veCostos = $this->veCostos(null);
        $red = ComparacionDeLocales::de(new Periodo(null, $periodo->desde, $periodo->hasta), $veCostos);

        return new JsonResponse([...$red, 'locales' => array_map(fn (array $local): array => [
            ...$local,
            'costo_laboral_bp' => $veCostos
                ? PesoLaboral::enPuntosBasicos(new Periodo($local['local_id'], $periodo->desde, $periodo->hasta), $local['venta_neta_cent'])
                : null,
        ], $red['locales'])]);
    }

    public function impacto(Request $peticion): JsonResponse
    {
        return new JsonResponse(ImpactoDelSistema::medir(PeriodoPedido::local($peticion), now()));
    }

    public function avisos(): JsonResponse
    {
        $permisos = $this->asignaciones->permisosDe(PersonaActual::exigir());

        return new JsonResponse(['datos' => [...AvisosVigentes::para($permisos, now()), ...$this->gestion->para($permisos)]]);
    }

    private function veCostos(?int $localId): bool
    {
        return $this->asignaciones->permisosDe(PersonaActual::exigir())->tiene(Capacidad::ReporteFinanciero, $localId);
    }

    /** @return array{desde: string, hasta: string, venta_neta_cent: int}|null */
    private static function anterior(Periodo $periodo): ?array
    {
        $previo = $periodo->anterior();
        $antes = VentasDelPeriodo::de($previo)->total();

        return $antes->vacio() ? null : ['desde' => $previo->desde, 'hasta' => $previo->hasta, 'venta_neta_cent' => $antes->ventaNetaCent];
    }

    private static function promedioPorDia(VentasDelPeriodo $ventas): ?int
    {
        $conVentas = $ventas->por('dia')->filter(fn (TotalesDeVenta $totales): bool => $totales->cuentas > 0);

        return Proporcion::promedio((int) $conVentas->sum(fn (TotalesDeVenta $totales): int => $totales->ventaNetaCent), $conVentas->count());
    }

    /** @return list<array{dia: string, venta_neta_cent: int, cuentas: int, ticket_promedio_cent: int|null, frente_al_promedio_bp: int|null}> */
    private static function porDia(VentasDelPeriodo $ventas): array
    {
        $dias = $ventas->por('dia');
        $promedio = self::promedioPorDia($ventas);
        $filas = [];
        if ($dias->isNotEmpty()) {
            $ultimo = CarbonImmutable::parse((string) $dias->keys()->max());
            for ($dia = CarbonImmutable::parse((string) $dias->keys()->min()); $dia <= $ultimo; $dia = $dia->addDay()) {
                $totales = $dias->get($dia->toDateString()) ?? new TotalesDeVenta;
                $filas[] = [
                    'dia' => $dia->toDateString(), 'venta_neta_cent' => $totales->ventaNetaCent, 'cuentas' => $totales->cuentas, 'ticket_promedio_cent' => $totales->ticketCent,
                    'frente_al_promedio_bp' => $promedio === null ? null : Proporcion::enPuntosBasicos($totales->ventaNetaCent - $promedio, $promedio),
                ];
            }
        }

        return $filas;
    }

    /** @return list<array{hora: int, venta_neta_cent: int, cuentas: int}> */
    private static function porHora(VentasDelPeriodo $ventas, Periodo $periodo): array
    {
        $horas = $ventas->por('hora');
        if ($horas->isEmpty()) {
            return [];
        }
        $corte = (int) Local::query()->when($periodo->localId !== null, fn ($locales) => $locales->whereKey($periodo->localId))->min('hora_corte');
        $lugares = $horas->keys()->map(fn (int|string $hora): int => ((int) $hora - $corte + 24) % 24);

        return array_map(function (int $lugar) use ($horas, $corte): array {
            $hora = ($lugar + $corte) % 24;
            $totales = $horas->get($hora) ?? new TotalesDeVenta;

            return ['hora' => $hora, 'venta_neta_cent' => $totales->ventaNetaCent, 'cuentas' => $totales->cuentas];
        }, range((int) $lugares->min(), (int) $lugares->max()));
    }

    /**
     * @param  Collection<array-key, TotalesDeVenta>  $grupos
     * @param  callable(int|string): array<string, mixed>  $presentar
     * @return list<array<string, mixed>>
     */
    private static function deMayorAMenor(Collection $grupos, callable $presentar): array
    {
        return array_values($grupos->reject(fn (TotalesDeVenta $totales): bool => $totales->vacio())
            ->sortByDesc(fn (TotalesDeVenta $totales): int => $totales->ventaNetaCent)
            ->map(fn (TotalesDeVenta $totales, int|string $clave): array => [
                ...$presentar($clave),
                'venta_neta_cent' => $totales->ventaNetaCent,
                'cuentas' => $totales->cuentas,
                'ticket_promedio_cent' => $totales->ticketCent,
            ])->all());
    }

    /**
     * @param  Collection<int, array{producto_id: int|null, nombre: string, totales: TotalesDeVenta}>  $platos
     * @return list<array<string, mixed>>
     */
    private static function losQueMasDejan(Collection $platos): array
    {
        return array_values($platos->filter(fn (array $plato): bool => $plato['producto_id'] !== null
                && $plato['totales']->ventaSinCostoCent === 0 && $plato['totales']->contribucionCent > 0)
            ->sortByDesc(fn (array $plato): int => $plato['totales']->contribucionCent)
            ->take(self::PLATOS_DEL_RESUMEN)
            ->map(fn (array $plato): array => [
                'producto_id' => $plato['producto_id'],
                'nombre' => $plato['nombre'],
                'unidades_mil' => $plato['totales']->unidadesMil,
                'contribucion_cent' => $plato['totales']->contribucionCent,
            ])->all());
    }
}
