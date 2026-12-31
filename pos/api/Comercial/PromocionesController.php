<?php

namespace Pos\Api\Comercial;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Pos\Api\Busqueda;
use Pos\Api\Canales\Fechas;
use Pos\Api\Motivo;
use Pos\Application\Comercial\AdministrarPromociones;
use Pos\Domain\Comercial\TipoDePromocion;
use Pos\Domain\Reportes\CanalDeVenta;
use Pos\Infrastructure\Comercial\Promocion;
use Pos\Infrastructure\Comercial\UsosDePromociones;

final class PromocionesController
{
    private const array CONDICION_POR_ESTADO = [
        'archivada' => 'not activa',
        'programada' => 'activa and desde > ?::timestamptz',
        'terminada' => 'activa and hasta <= ?::timestamptz',
        'vigente' => 'activa and desde <= ?::timestamptz and (hasta is null or hasta > ?::timestamptz)',
    ];

    public function listar(Request $peticion): JsonResponse
    {
        Fechas::revisar($peticion);
        $estados = Filtros::opciones($peticion, 'estado', array_keys(self::CONDICION_POR_ESTADO));
        $tipos = Filtros::opciones($peticion, 'tipo', array_column(TipoDePromocion::cases(), 'value'));
        $canales = Filtros::opciones($peticion, 'canal', array_column(CanalDeVenta::cases(), 'value'));
        $locales = Filtros::ids($peticion, 'local_id');
        $conCupon = Filtros::siONo($peticion, 'requiere_cupon');
        $consulta = Promocion::query()
            ->when($peticion->filled('desde'), fn (Builder $promociones) => $promociones->whereRaw("(hasta is null or (hasta at time zone 'America/Lima') > ?::date)", [$peticion->string('desde')->value()]))
            ->when($peticion->filled('hasta'), fn (Builder $promociones) => $promociones->whereRaw("(desde at time zone 'America/Lima')::date <= ?::date", [$peticion->string('hasta')->value()]))
            ->when($estados !== [], fn (Builder $promociones) => $promociones->where(function (Builder $grupo) use ($estados): void {
                foreach ($estados as $estado) {
                    $condicion = self::CONDICION_POR_ESTADO[$estado];
                    $grupo->orWhereRaw("($condicion)", array_fill(0, substr_count($condicion, '?'), now()->toIso8601String()));
                }
            }))
            ->when($tipos !== [], fn (Builder $promociones) => $promociones->whereIn('tipo', $tipos))
            ->when($canales !== [], fn (Builder $promociones) => $promociones->where(function (Builder $grupo) use ($canales): void {
                $grupo->whereRaw("coalesce(jsonb_array_length(nullif(regla->'canales', 'null')), 0) = 0");
                foreach ($canales as $canal) {
                    $grupo->orWhereRaw("regla->'canales' @> to_jsonb(?::text)", [$canal]);
                }
            }))
            ->when($locales !== [], fn (Builder $promociones) => $promociones->whereRaw('(locales is null or locales && ?::bigint[])', ['{'.implode(',', $locales).'}']))
            ->when($conCupon !== null, fn (Builder $promociones) => $promociones->where('requiere_cupon', $conCupon));
        Busqueda::aplicar($peticion, $consulta, ['nombre']);

        return Pagina::de($peticion, $consulta, new Orden('promociones', ['id' => 'desc']), self::presentar(...));
    }

    public function ver(int $promocion): JsonResponse
    {
        return new JsonResponse(self::presentar(Promocion::query()->findOrFail($promocion)));
    }

    public function crear(Request $peticion): JsonResponse
    {
        return $this->ver(AdministrarPromociones::crear($peticion->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'tipo' => ['required', Rule::enum(TipoDePromocion::class)],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'locales' => ['nullable', 'list', 'max:200'],
            'locales.*' => ['integer:strict', 'distinct'],
            'requiere_cupon' => ['sometimes', 'required', 'boolean'],
            'usos_maximos' => ['nullable', 'integer:strict', 'min:1', 'max:1000000'],
            'usos_por_cliente' => ['nullable', 'integer:strict', 'min:1', 'max:1000'],
            'regla' => ['required', 'array'],
            'regla.porcentaje_bp' => ['nullable', 'integer:strict', 'min:1', 'max:10000'],
            'regla.monto_cent' => ['nullable', 'integer:strict', 'min:1', 'max:100000000'],
            'regla.lleva' => ['nullable', 'integer:strict', 'min:2', 'max:50'],
            'regla.paga' => ['nullable', 'integer:strict', 'min:1', 'max:49'],
            'regla.precio_cent' => ['nullable', 'integer:strict', 'min:0', 'max:100000000'],
            'regla.tope_cent' => ['nullable', 'integer:strict', 'min:1', 'max:100000000'],
            'regla.minimo_cent' => ['nullable', 'integer:strict', 'min:1', 'max:100000000'],
            'regla.producto_ids' => ['nullable', 'list', 'max:500'],
            'regla.producto_ids.*' => ['integer:strict', 'distinct'],
            'regla.categoria_ids' => ['nullable', 'list', 'max:100'],
            'regla.categoria_ids.*' => ['integer:strict', 'distinct'],
            'regla.canales' => ['nullable', 'list', 'max:20'],
            'regla.canales.*' => [Rule::enum(CanalDeVenta::class), 'distinct'],
            'regla.dias' => ['nullable', 'list', 'max:7'],
            'regla.dias.*' => ['integer:strict', 'min:1', 'max:7', 'distinct'],
            'regla.hora_desde' => ['nullable', 'date_format:H:i'],
            'regla.hora_hasta' => ['nullable', 'date_format:H:i'],
        ]))->id)->setStatusCode(201);
    }

    public function editar(Request $peticion, int $promocion): JsonResponse
    {
        AdministrarPromociones::editar($promocion, $peticion->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:120'],
            'tipo' => ['sometimes', 'required', Rule::enum(TipoDePromocion::class)],
            'desde' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'hasta' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'locales' => ['sometimes', 'nullable', 'list', 'max:200'],
            'locales.*' => ['integer:strict', 'distinct'],
            'requiere_cupon' => ['sometimes', 'required', 'boolean'],
            'usos_maximos' => ['sometimes', 'nullable', 'integer:strict', 'min:1', 'max:1000000'],
            'usos_por_cliente' => ['sometimes', 'nullable', 'integer:strict', 'min:1', 'max:1000'],
            'regla' => ['sometimes', 'required', 'array'],
            'regla.porcentaje_bp' => ['nullable', 'integer:strict', 'min:1', 'max:10000'],
            'regla.monto_cent' => ['nullable', 'integer:strict', 'min:1', 'max:100000000'],
            'regla.lleva' => ['nullable', 'integer:strict', 'min:2', 'max:50'],
            'regla.paga' => ['nullable', 'integer:strict', 'min:1', 'max:49'],
            'regla.precio_cent' => ['nullable', 'integer:strict', 'min:0', 'max:100000000'],
            'regla.tope_cent' => ['nullable', 'integer:strict', 'min:1', 'max:100000000'],
            'regla.minimo_cent' => ['nullable', 'integer:strict', 'min:1', 'max:100000000'],
            'regla.producto_ids' => ['nullable', 'list', 'max:500'],
            'regla.producto_ids.*' => ['integer:strict', 'distinct'],
            'regla.categoria_ids' => ['nullable', 'list', 'max:100'],
            'regla.categoria_ids.*' => ['integer:strict', 'distinct'],
            'regla.canales' => ['nullable', 'list', 'max:20'],
            'regla.canales.*' => [Rule::enum(CanalDeVenta::class), 'distinct'],
            'regla.dias' => ['nullable', 'list', 'max:7'],
            'regla.dias.*' => ['integer:strict', 'min:1', 'max:7', 'distinct'],
            'regla.hora_desde' => ['nullable', 'date_format:H:i'],
            'regla.hora_hasta' => ['nullable', 'date_format:H:i'],
        ]));

        return $this->ver($promocion);
    }

    public function archivar(Request $peticion, int $promocion): Response
    {
        AdministrarPromociones::archivar($promocion, Motivo::de($peticion));

        return response()->noContent();
    }

    public function reactivar(int $promocion): Response
    {
        AdministrarPromociones::reactivar($promocion);

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private static function presentar(Promocion $promocion): array
    {
        return [
            'id' => $promocion->id,
            ...AdministrarPromociones::comoDatos($promocion),
            'activa' => $promocion->activa,
            'estado' => match (true) {
                ! $promocion->activa => 'archivada',
                $promocion->desde->isFuture() => 'programada',
                $promocion->hasta?->isPast() === true => 'terminada',
                default => 'vigente',
            },
            'usos' => UsosDePromociones::porPromocion([$promocion->id])[$promocion->id] ?? 0,
        ];
    }
}
