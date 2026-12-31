<?php

namespace Pos\Infrastructure\Costeo;

use Carbon\CarbonImmutable;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Calculo\AfectacionIgv;
use Pos\Domain\Calculo\CalculadoraDeLinea;
use Pos\Domain\Calculo\LineaPorCalcular;
use Pos\Domain\Costeo\AlertaDePrecio;
use Pos\Domain\Costeo\LibroDeCostos;
use Pos\Domain\Costeo\Margen;
use Pos\Domain\Costeo\PlatoAfectado;

final readonly class CartaConCostos
{
    private const int UNA_UNIDAD_MIL = 1000;

    public function __construct(
        private RecetasGuardadas $recetas,
        private TasaDelIgv $tasas,
    ) {}

    /** @return list<PlatoDeCarta> */
    public function listar(int $localId, int $listaPrecioId, string $fecha): array
    {
        $libro = $this->libroDe($localId);
        $recetas = $this->recetas->dePlatos();

        return array_map(function (array $plato) use ($libro, $recetas): PlatoDeCarta {
            [$fila, $valorVenta] = $plato;
            $receta = $recetas[$fila->id] ?? null;
            $costeado = $receta === null ? null : $libro->costear($receta);

            return new PlatoDeCarta(
                $fila->id,
                $fila->categoria_id,
                $fila->nombre,
                (int) $fila->getAttribute('precio_cent'),
                $valorVenta,
                $receta?->versionId,
                $costeado?->receta->costoMc,
                $costeado->sinCosto ?? [],
                $costeado === null || $costeado->sinCosto !== [] ? null : Margen::calcular($valorVenta, $costeado->receta->costoMc),
            );
        }, $this->platosConPrecio($listaPrecioId, $fecha));
    }

    /** @return list<PlatoAfectado> */
    public function platosCuyoMargenCae(
        int $localId,
        int $listaPrecioId,
        string $fecha,
        int $insumoId,
        int $costoAnteriorMc,
        int $costoNuevoMc,
    ): array {
        $libro = $this->libroDe($localId);
        $recetas = $this->recetas->dePlatos();
        $afectados = [];
        foreach ($this->platosConPrecio($listaPrecioId, $fecha) as [$fila, $valorVenta]) {
            $receta = $recetas[$fila->id] ?? null;
            if ($receta !== null && $libro->usa($receta, $insumoId)) {
                $despues = $libro->con($insumoId, $costoNuevoMc)->costear($receta);
                $afectados[] = new PlatoAfectado(
                    $fila->id,
                    $valorVenta,
                    $libro->con($insumoId, $costoAnteriorMc)->costear($receta)->receta->costoMc,
                    $despues->receta->costoMc,
                    $despues->sinCosto === [],
                );
            }
        }

        return AlertaDePrecio::platosCuyoMargenCae($afectados);
    }

    public function libroDe(int $localId): LibroDeCostos
    {
        $promedios = Saldo::query()->whereIn('almacen_id', Almacen::query()->select('id')->where('local_id', $localId))
            ->pluck('costo_promedio_mc', 'insumo_id')->all();

        return new LibroDeCostos($promedios, $this->recetas->dePreparaciones());
    }

    /** @return list<array{Plato, int}> */
    private function platosConPrecio(int $listaPrecioId, string $fecha): array
    {
        $tasa = $this->tasas->vigente($fecha) ?? throw Problema::de(CodigoDeError::DatosInvalidos, ['fecha' => 'La empresa no tiene un régimen de IGV para esa fecha.']);
        $precio = DB::table('precio')->select('precio_cent')->whereColumn('precio.tenant_id', 'producto.tenant_id')
            ->whereColumn('precio.producto_id', 'producto.id')->where('lista_precio_id', $listaPrecioId)->whereNull('anulado_en')->where('vigente_desde', '<=', CarbonImmutable::now()->utc()->format('Y-m-d H:i:s.uP'))
            ->whereRaw("vigente_desde < ((?::date + 1)::timestamp at time zone '".Calendario::ZONA."')", [$fecha])
            ->orderByDesc('vigente_desde')->limit(1);

        return array_values(Plato::query()->select('producto.*')->selectSub($precio, 'precio_cent')->where('activo', true)
            ->orderBy('id')->get()
            ->filter(fn (Plato $plato): bool => $plato->getAttribute('precio_cent') !== null)
            ->map(fn (Plato $plato): array => [$plato, CalculadoraDeLinea::calcular(new LineaPorCalcular(
                (int) $plato->getAttribute('precio_cent'),
                self::UNA_UNIDAD_MIL,
                0,
                $plato->afectacion_igv,
                $plato->afectacion_igv === AfectacionIgv::Gravada->value ? $tasa : 0,
            ))->valorVentaCent])->all());
    }
}
