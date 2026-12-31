<?php

namespace Pos\Application\Reportes;

use Carbon\CarbonImmutable;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Permisos\PermisosDePersona;
use Pos\Domain\Reportes\Proporcion;
use Pos\Infrastructure\Configuracion\TasasDeLaEmpresa;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Costeo\CartaConCostos;
use Pos\Infrastructure\Costeo\ListasDelLocal;
use Pos\Infrastructure\Costeo\PlatoDeCarta;
use Pos\Infrastructure\Costeo\TasaDelIgv;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Reportes\Periodo;
use Pos\Infrastructure\Reportes\VentasDelPeriodo;

final readonly class AvisosDeGestion
{
    private const int DIAS_DE_COSTO_LABORAL = 7;

    private const int DIAS_ANTES_DEL_CAMBIO_DE_TASA = 30;

    public function __construct(private CartaConCostos $carta, private ListasDelLocal $listas, private TasaDelIgv $tasas) {}

    /** @return list<array<string, mixed>> */
    public function para(PermisosDePersona $permisos): array
    {
        $locales = Local::query()->where('activo', true)->orderBy('nombre')->orderBy('id')->get();
        $laborales = [];
        $platos = [];
        $veLaTasa = $permisos->tiene(Capacidad::ReporteFinanciero, null);
        foreach ($locales as $local) {
            if ($permisos->tiene(Capacidad::ReporteFinanciero, $local->id)) {
                $veLaTasa = true;
                $laborales[] = $this->costoLaboral($local);
            }
            if ($permisos->tiene(Capacidad::RecetaVerCosto, $local->id)) {
                $platos[] = $this->platoDeMenorMargen($local);
            }
        }

        return array_values(array_filter([...$laborales, ...$platos, $veLaTasa ? $this->cambioDeTasa() : null]));
    }

    /** @return array<string, mixed>|null */
    private function costoLaboral(Local $local): ?array
    {
        $meta = $local->getAttribute('meta_laboral_bp');
        if ($meta === null) {
            return null;
        }
        $hoy = CarbonImmutable::parse(Calendario::diaOperativo($local->id));
        $periodo = new Periodo($local->id, $hoy->subDays(self::DIAS_DE_COSTO_LABORAL)->toDateString(), $hoy->subDay()->toDateString());
        $parte = PesoLaboral::enPuntosBasicos($periodo, VentasDelPeriodo::de($periodo)->total()->ventaNetaCent);

        return $parte === null || $parte <= $meta ? null : self::aviso('costo_laboral_alto', $local, [], [
            'valor_bp' => $parte, 'referencia_bp' => $meta, 'desde' => $periodo->desde, 'hasta' => $periodo->hasta,
        ]);
    }

    /** @return array<string, mixed>|null */
    private function platoDeMenorMargen(Local $local): ?array
    {
        $hoy = Calendario::hoy();
        $lista = $this->listas->para($local->id)[0] ?? null;
        if ($lista === null || $this->tasas->vigente($hoy) === null) {
            return null;
        }
        $margenes = [];
        foreach ($this->carta->listar($local->id, $lista->id, $hoy) as $plato) {
            if ($plato->margen?->margenBp !== null) {
                $margenes[] = [$plato->margen->margenBp, $plato];
            }
        }
        usort($margenes, fn (array $uno, array $otro): int => $uno[0] <=> $otro[0]);
        $promedio = Proporcion::promedio(array_sum(array_column($margenes, 0)), count($margenes));
        if ($promedio === null || $margenes === [] || $margenes[0][0] >= $promedio) {
            return null;
        }
        /** @var PlatoDeCarta $peor */
        [$menor, $peor] = $margenes[0];

        return self::aviso('margen_bajo', $local, [$peor->nombre], ['valor_bp' => $menor, 'referencia_bp' => $promedio, 'producto_id' => $peor->productoId]);
    }

    /** @return array<string, mixed>|null */
    private function cambioDeTasa(): ?array
    {
        $hoy = Calendario::hoy();
        $cambio = TasasDeLaEmpresa::proximoCambio($hoy, CarbonImmutable::parse($hoy)->addDays(self::DIAS_ANTES_DEL_CAMBIO_DE_TASA)->toDateString());

        return $cambio === null ? null : self::aviso('cambio_de_tasa', null, [], $cambio);
    }

    /**
     * @param  list<string>  $nombres
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private static function aviso(string $tipo, ?Local $local, array $nombres, array $datos): array
    {
        return ['tipo' => $tipo, 'local_id' => $local?->id, 'local' => $local?->nombre, 'cantidad' => 1, 'nombres' => $nombres, 'datos' => $datos];
    }
}
