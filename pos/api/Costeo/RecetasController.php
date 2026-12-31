<?php

namespace Pos\Api\Costeo;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Application\Costeo\AdministrarRecetas;
use Pos\Application\Costeo\ConsultarReceta;
use Pos\Domain\Costeo\Ingrediente;
use Pos\Domain\Costeo\LineaDeReceta;
use Pos\Infrastructure\Costeo\Insumo;
use Pos\Infrastructure\Costeo\Plato;
use Pos\Infrastructure\Costeo\Receta;
use Pos\Infrastructure\Costeo\RecetasGuardadas;
use Pos\Infrastructure\Costeo\VersionDeReceta;
use Pos\Infrastructure\Permisos\Persona;

final readonly class RecetasController
{
    public function __construct(
        private AdministrarRecetas $administrar,
        private RecetasGuardadas $recetas,
        private ConsultarReceta $consultar,
        private VeCostos $veCostos,
    ) {}

    public function verDePlato(Request $peticion, int $producto): JsonResponse
    {
        Plato::query()->findOrFail($producto);

        return $this->ver($peticion, $this->recetas->deProducto($producto));
    }

    public function verDePreparacion(Request $peticion, int $insumo): JsonResponse
    {
        Insumo::query()->findOrFail($insumo);

        return $this->ver($peticion, $this->recetas->deInsumo($insumo));
    }

    public function versionesDePlato(Request $peticion, int $producto): JsonResponse
    {
        Plato::query()->findOrFail($producto);

        return $this->versiones($peticion, $this->recetas->deProducto($producto));
    }

    public function versionesDePreparacion(Request $peticion, int $insumo): JsonResponse
    {
        Insumo::query()->findOrFail($insumo);

        return $this->versiones($peticion, $this->recetas->deInsumo($insumo));
    }

    public function guardarDePlato(Request $peticion, int $producto): JsonResponse
    {
        $peticion->validate([
            'ingredientes' => ['required', 'array', 'min:1', 'max:100'],
            'ingredientes.*.insumo_id' => ['required', 'integer:strict', 'min:1', 'distinct'],
            'ingredientes.*.cantidad_neta_mil' => ['required', 'integer:strict', 'min:1', 'max:1000000000000'],
            'ingredientes.*.rendimiento_bp' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:10000'],
            'procedimiento' => ['nullable', 'string', 'max:5000'],
        ]);
        $this->administrar->guardarDePlato($producto, self::ingredientes($peticion), self::procedimiento($peticion));

        return self::guardada($this->recetas->deProducto($producto), $this->recetas);
    }

    public function guardarDePreparacion(Request $peticion, int $insumo): JsonResponse
    {
        $peticion->validate([
            'ingredientes' => ['required', 'array', 'min:1', 'max:100'],
            'ingredientes.*.insumo_id' => ['required', 'integer:strict', 'min:1', 'distinct'],
            'ingredientes.*.cantidad_neta_mil' => ['required', 'integer:strict', 'min:1', 'max:1000000000000'],
            'ingredientes.*.rendimiento_bp' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:10000'],
            'rendimiento_mil' => ['required', 'integer:strict', 'min:1', 'max:2000000000'],
            'procedimiento' => ['nullable', 'string', 'max:5000'],
        ]);
        $this->administrar->guardarDePreparacion($insumo, self::ingredientes($peticion), $peticion->integer('rendimiento_mil'), self::procedimiento($peticion));

        return self::guardada($this->recetas->deInsumo($insumo), $this->recetas);
    }

    private function ver(Request $peticion, ?Receta $receta): JsonResponse
    {
        $peticion->validate(['numero' => ['nullable', 'regex:/^[1-9][0-9]{0,8}$/']]);
        $localId = $peticion->filled('local_id') ? $peticion->integer('local_id') : null;

        return new JsonResponse($this->consultar->abrir(
            $receta,
            $peticion->filled('numero') ? $peticion->integer('numero') : null,
            $localId !== null && $this->veCostos->en($localId) ? $localId : null,
        ));
    }

    private function versiones(Request $peticion, ?Receta $receta): JsonResponse
    {
        $consulta = VersionDeReceta::query()->where('receta_id', $receta->id ?? 0);
        $personas = Persona::query()->whereIn('id', $consulta->clone()->select('creado_por'))->pluck('nombre', 'id');

        return Pagina::de($peticion, $consulta, new Orden('versiones-'.($receta->id ?? 0), ['numero' => 'desc']), fn (VersionDeReceta $version): array => [
            'id' => $version->id,
            'numero' => $version->numero,
            'vigente_desde' => $version->vigente_desde,
            'creado_por' => $personas[$version->creado_por] ?? null,
        ]);
    }

    private static function guardada(?Receta $receta, RecetasGuardadas $recetas): JsonResponse
    {
        $version = $receta === null ? null : $recetas->versionVigente($receta);

        return new JsonResponse(['version' => ['id' => $version?->id, 'numero' => $version?->numero]], 201);
    }

    /** @return list<Ingrediente> */
    private static function ingredientes(Request $peticion): array
    {
        return array_values($peticion->collect('ingredientes')->map(function (mixed $linea): Ingrediente {
            $datos = new Request((array) $linea);

            return new Ingrediente(
                $datos->integer('insumo_id'),
                $datos->integer('cantidad_neta_mil'),
                $datos->integer('rendimiento_bp', LineaDeReceta::RENDIMIENTO_COMPLETO_BP),
            );
        })->all());
    }

    private static function procedimiento(Request $peticion): ?string
    {
        $texto = trim($peticion->string('procedimiento')->value());

        return $texto === '' ? null : $texto;
    }
}
