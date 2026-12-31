<?php

namespace Pos\Api\Personal;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Pos\Api\Periodo;
use Pos\Application\Personal\ErrorDePersonal;
use Pos\Application\Personal\Liquidar;
use Pos\Domain\Personal\ReglaDeReparto;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Permisos\Persona;
use Pos\Infrastructure\Personal\LineaDeLiquidacion;
use Pos\Infrastructure\Personal\Liquidacion;
use Pos\Infrastructure\Personal\PersonalDelLocal;
use Pos\Infrastructure\Personal\TipoDeLiquidacion;

final class LiquidacionesController
{
    public function listar(Request $peticion): JsonResponse
    {
        $consulta = self::consulta(self::tipo($peticion))
            ->when($peticion->filled('local_id'), fn ($filas) => $filas->where('local_id', $peticion->integer('local_id')));

        return Pagina::de($peticion, $consulta, new Orden('liquidaciones', ['desde' => 'desc']), self::presentar(...));
    }

    public function ver(Request $peticion, int $liquidacion): JsonResponse
    {
        $guardada = self::consulta(self::tipo($peticion))->with('lineas')->findOrFail($liquidacion);

        return new JsonResponse([
            ...self::presentar($guardada),
            'factores' => $guardada->getAttribute('factores'),
            'pozo_actual_cent' => PersonalDelLocal::pozoCent($guardada->tipo, $guardada->local_id, $guardada->desde, $guardada->hasta),
            'lineas' => $guardada->lineas->map(fn (LineaDeLiquidacion $linea): array => $linea->only(['usuario_id', 'nombre', 'puesto', 'horas_mil', 'factor_bp', 'monto_cent']))->all(),
        ]);
    }

    public function calcular(Request $peticion): JsonResponse
    {
        $reparto = Liquidar::calcular(self::tipo($peticion), ...self::pedido($peticion));

        return new JsonResponse([
            'pozo_cent' => $reparto->pozoCent,
            'impedimentos' => array_map(fn (ErrorDePersonal $error): array => ['codigo' => $error->value, 'detalle' => $error->problema()->detalle], $reparto->impedimentos),
            'lineas' => $reparto->lineas,
            'revision' => $reparto->revision,
        ]);
    }

    public function cerrar(Request $peticion): JsonResponse
    {
        $peticion->validate(['revision' => ['required', 'string', 'max:64']]);
        $tipo = self::tipo($peticion);
        $cerrada = Liquidar::cerrar($tipo, ...self::pedido($peticion), revision: $peticion->string('revision')->value());

        return new JsonResponse(self::presentar(self::consulta($tipo)->findOrFail($cerrada->id)), 201);
    }

    /** @return array{localId: int, desde: string, hasta: string, regla: ReglaDeReparto, factores: array<string, int>} */
    private static function pedido(Request $peticion): array
    {
        $peticion->validate([
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d'],
            'regla' => ['required', 'in:horas,partes_iguales,horas_ponderadas'],
            'factores' => ['nullable', 'array', 'max:100'],
            'factores.*.puesto' => ['present', 'nullable', 'string', 'max:80', 'distinct'],
            'factores.*.factor_bp' => ['required', 'integer:strict', 'min:0', 'max:1000000'],
        ]);
        $periodo = Periodo::de($peticion);
        $factores = [];
        foreach ($peticion->array('factores') as $factor) {
            $factores[(string) $factor['puesto']] = $factor['factor_bp'];
        }

        return [
            'localId' => $peticion->integer('local_id'),
            'desde' => $periodo->desde,
            'hasta' => $periodo->hasta,
            'regla' => ReglaDeReparto::from($peticion->string('regla')->value()),
            'factores' => $factores,
        ];
    }

    private static function tipo(Request $peticion): TipoDeLiquidacion
    {
        return str_contains($peticion->path(), 'liquidaciones/recargos') ? TipoDeLiquidacion::Recargo : TipoDeLiquidacion::Propina;
    }

    /** @return Builder<Liquidacion> */
    private static function consulta(TipoDeLiquidacion $tipo): Builder
    {
        return Liquidacion::query()->where('tipo', $tipo)->select('liquidacion.*')
            ->selectSub(Local::query()->select('nombre')->whereColumn('local.id', 'liquidacion.local_id'), 'local')
            ->selectSub(Persona::query()->select('nombre')->whereColumn('usuario.id', 'liquidacion.cerrada_por'), 'cerro');
    }

    /** @return array<string, mixed> */
    private static function presentar(Liquidacion $liquidacion): array
    {
        return [
            ...$liquidacion->only(['id', 'local_id', 'local', 'desde', 'hasta', 'pozo_cent', 'cerro']),
            'regla' => $liquidacion->regla->value,
            'cerrada_en' => Carbon::parse($liquidacion->getRawOriginal('cerrada_en'))->toIso8601ZuluString(),
        ];
    }
}
