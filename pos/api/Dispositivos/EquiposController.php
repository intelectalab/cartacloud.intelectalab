<?php

namespace Pos\Api\Dispositivos;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Pos\Api\Busqueda;
use Pos\Application\Dispositivos\AdministrarEquipos;
use Pos\Infrastructure\Dispositivos\CajaConEquipo;
use Pos\Infrastructure\Dispositivos\Dispositivo;
use Pos\Infrastructure\Dispositivos\Serie;

final readonly class EquiposController
{
    public function __construct(private AdministrarEquipos $equipos) {}

    public function listar(Request $peticion): JsonResponse
    {
        $consulta = CajaConEquipo::consulta()->where('activa', true)
            ->when($peticion->filled('local_id'), fn ($cajas) => $cajas->where('local_id', $peticion->integer('local_id')));
        Busqueda::aplicar($peticion, $consulta, ['nombre']);

        return Pagina::de($peticion, $consulta, new Orden('equipos', ['nombre' => 'asc']), self::presentar(...));
    }

    public function ver(int $caja): JsonResponse
    {
        $fila = CajaConEquipo::consulta()->with('anteriores')->findOrFail($caja);

        return new JsonResponse([
            ...self::presentar($fila),
            'series_congeladas' => array_values($fila->series->where('estado', 'congelada')->map(fn (Serie $serie): array => [
                ...$serie->only(['tipo', 'serie', 'ultimo_correlativo_recibido', 'congelada_motivo']), 'congelada_en' => self::hora($serie->congelada_en),
            ])->all()),
            'anteriores' => $fila->anteriores->map(fn (Dispositivo $equipo): array => [
                ...$equipo->only(['nombre', 'revocado_motivo']),
                'registrado_en' => $equipo->registrado_en->toIso8601String(), 'revocado_en' => $equipo->revocado_en?->toIso8601String(),
            ])->all(),
        ]);
    }

    public function crearEnlace(int $caja): JsonResponse
    {
        return new JsonResponse($this->equipos->crearEnlace($caja), 201);
    }

    public function forzar(Request $peticion, int $caja): JsonResponse
    {
        $peticion->validate(['motivo' => ['required', 'string', 'min:10', 'max:200']]);

        return new JsonResponse($this->equipos->forzar($caja, $peticion->string('motivo')->value()));
    }

    public function liberar(Request $peticion): Response
    {
        $peticion->validate([
            'cola_pendiente' => ['required', 'integer:strict', 'min:0'],
            'series' => ['present', 'array', 'max:20'],
            'series.*.serie' => ['required', 'string', 'max:4', 'distinct'],
            'series.*.ultimo_correlativo' => ['required', 'integer:strict', 'min:0'],
        ]);
        /** @var array<string, int> $correlativos */
        $correlativos = array_column($peticion->array('series'), 'ultimo_correlativo', 'serie');
        $this->equipos->liberar(ExigirDispositivo::de($peticion), $peticion->integer('cola_pendiente'), $correlativos);

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private static function presentar(CajaConEquipo $caja): array
    {
        $equipo = $caja->equipo;

        return [
            'caja_id' => $caja->id,
            'caja' => $caja->nombre,
            'local_id' => $caja->local_id,
            'local' => $caja->local->nombre,
            'activa' => $caja->activa,
            'equipo' => $equipo === null ? null : [
                ...$equipo->only(['nombre', 'modo', 'desfase_ms', 'version_app']),
                'registrado_en' => $equipo->registrado_en->toIso8601String(), 'ultimo_contacto' => $equipo->ultimo_contacto?->toIso8601String(),
            ],
            'series' => array_values($caja->series->where('estado', 'activa')
                ->map(fn (Serie $serie): array => $serie->only(['id', 'tipo', 'serie', 'ultimo_correlativo_recibido', 'estado']))->all()),
            'codigo_vence_en' => self::hora($caja->codigo?->vence_en),
        ];
    }

    private static function hora(?string $valor): ?string
    {
        return $valor === null ? null : Carbon::parse($valor)->toIso8601String();
    }
}
