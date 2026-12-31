<?php

namespace Pos\Application\Costeo;

use Core\Audit\Bitacora;
use Pos\Domain\Costeo\CosteoDeReceta;
use Pos\Domain\Costeo\Costo;
use Pos\Domain\Costeo\Ingrediente;
use Pos\Domain\Costeo\LineaCosteada;
use Pos\Domain\Costeo\LineaDeReceta;
use Pos\Domain\Costeo\RecetaVigente;
use Pos\Infrastructure\Costeo\AlergenosGuardados;
use Pos\Infrastructure\Costeo\CartaConCostos;
use Pos\Infrastructure\Costeo\Insumo;
use Pos\Infrastructure\Costeo\Receta;
use Pos\Infrastructure\Costeo\RecetasGuardadas;

final readonly class ConsultarReceta
{
    private const int MILESIMAS_POR_UNIDAD = 1000;

    private const array SIN_RECETA = ['version' => null, 'alergenos' => [], 'costo' => null];

    public function __construct(
        private RecetasGuardadas $recetas,
        private AlergenosGuardados $alergenos,
        private CartaConCostos $carta,
    ) {}

    /** @return array<string, mixed> */
    public function abrir(?Receta $receta, ?int $numero, ?int $localConCostos): array
    {
        $vigente = $receta === null ? null : $this->recetas->versionVigente($receta);
        if ($receta === null || $vigente === null) {
            return self::SIN_RECETA;
        }
        $version = $numero === null ? $vigente : $this->recetas->version($receta, $numero);
        $contenido = $this->recetas->contenidoDe($version);
        $preparaciones = $this->recetas->dePreparaciones();
        $insumos = Insumo::query()->findMany(self::insumosDe($contenido, ...$preparaciones))->keyBy('id');
        $costeado = $localConCostos === null ? null : $this->carta->libroDe($localConCostos)->costear($contenido);
        $lineas = $costeado->receta->lineas ?? self::sinCosto($contenido);

        Bitacora::registrar(
            AccionDeCosteo::VerReceta,
            $receta->producto_id === null ? 'insumo' : 'producto',
            (int) ($receta->producto_id ?? $receta->insumo_id),
            ['version' => $version->id],
        );

        return [
            'version' => [
                'id' => $version->id,
                'numero' => $version->numero,
                'vigente' => $version->id === $vigente->id,
                'vigente_desde' => $version->vigente_desde,
                'rendimiento_mil' => $version->rendimiento_mil,
                'procedimiento' => $version->procedimiento,
                'ingredientes' => array_map(fn (Ingrediente $ingrediente, LineaCosteada $linea): array => [
                    'insumo_id' => $ingrediente->insumoId,
                    'nombre' => $insumos[$ingrediente->insumoId]->nombre,
                    'unidad_consumo' => $insumos[$ingrediente->insumoId]->unidad_consumo,
                    'es_preparacion' => $insumos[$ingrediente->insumoId]->es_preparacion,
                    'cantidad_neta_mil' => $ingrediente->cantidadNetaMil,
                    'rendimiento_bp' => $ingrediente->rendimientoBp,
                    'cantidad_bruta_mil' => $linea->cantidadBrutaMil,
                    'costo_mc' => $costeado === null ? null : $linea->costoMc,
                ], $contenido->ingredientes, $lineas),
            ],
            'alergenos' => $this->alergenos->nombresEn(self::insumosDe($contenido, ...array_intersect_key(
                $preparaciones,
                array_flip(self::insumosDe($contenido)),
            ))),
            'costo' => $costeado === null ? null : [
                'costo_mc' => $costeado->receta->costoMc,
                'costo_unit_mc' => Costo::dividir($costeado->receta->costoMc * self::MILESIMAS_POR_UNIDAD, $version->rendimiento_mil),
                'sin_costo' => array_map(fn (int $id): array => ['insumo_id' => $id, 'nombre' => $insumos[$id]->nombre], $costeado->sinCosto),
            ],
        ];
    }

    /** @return list<int> */
    private static function insumosDe(RecetaVigente ...$recetas): array
    {
        return array_values(array_unique(array_merge(...array_map(
            fn (RecetaVigente $receta): array => array_map(fn (Ingrediente $ingrediente): int => $ingrediente->insumoId, $receta->ingredientes),
            array_values($recetas),
        ))));
    }

    /** @return list<LineaCosteada> */
    private static function sinCosto(RecetaVigente $receta): array
    {
        return CosteoDeReceta::dePlato(array_map(fn (Ingrediente $ingrediente): LineaDeReceta => new LineaDeReceta(
            $ingrediente->insumoId,
            false,
            $ingrediente->cantidadNetaMil,
            $ingrediente->rendimientoBp,
            0,
        ), $receta->ingredientes))->lineas;
    }
}
