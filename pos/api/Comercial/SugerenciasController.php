<?php

namespace Pos\Api\Comercial;

use Core\Api\Orden;
use Core\Api\Pagina;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Pos\Api\EnUtc;
use Pos\Api\Motivo;
use Pos\Application\Comercial\AdministrarReglasDeMaridaje;
use Pos\Infrastructure\Carta\Producto;
use Pos\Infrastructure\Comercial\ReglaDeMaridaje;
use Pos\Infrastructure\Permisos\Local;

final class SugerenciasController
{
    public function listar(Request $peticion): JsonResponse
    {
        $estados = Filtros::opciones($peticion, 'estado', ['activa', 'archivada']);
        $elegidos = Filtros::ids($peticion, 'producto_id');
        $consulta = ReglaDeMaridaje::query()
            ->when(count($estados) === 1, fn (Builder $reglas) => $reglas->where('activa', $estados === ['activa']))
            ->when($elegidos !== [], fn (Builder $reglas) => $reglas->where(fn (Builder $grupo) => $grupo->whereIn('producto_id', $elegidos)->orWhereIn('sugerir_producto_id', $elegidos)));
        $texto = trim($peticion->string('q')->value());
        if ($texto !== '') {
            $platos = Producto::query()->select('id')->where('nombre', 'ilike', '%'.addcslashes($texto, '\\%_').'%');
            $consulta->where(fn ($reglas) => $reglas->whereIn('producto_id', $platos)->orWhereIn('sugerir_producto_id', $platos));
        }

        return Pagina::de($peticion, $consulta, new Orden('reglas-maridaje', ['prioridad' => 'desc', 'id' => 'asc']), self::presentar(...));
    }

    public function ver(int $regla): JsonResponse
    {
        return new JsonResponse(self::presentar(ReglaDeMaridaje::query()->findOrFail($regla)));
    }

    public function crear(Request $peticion): JsonResponse
    {
        return $this->ver(AdministrarReglasDeMaridaje::crear($peticion->validate([
            'producto_id' => ['required', 'integer:strict'],
            'sugerir_producto_id' => ['required', 'integer:strict'],
            'texto' => ['nullable', 'string', 'max:120'],
            'prioridad' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:100'],
        ]))->id)->setStatusCode(201);
    }

    public function editar(Request $peticion, int $regla): JsonResponse
    {
        AdministrarReglasDeMaridaje::editar($regla, $peticion->validate([
            'producto_id' => ['sometimes', 'required', 'integer:strict'],
            'sugerir_producto_id' => ['sometimes', 'required', 'integer:strict'],
            'texto' => ['sometimes', 'nullable', 'string', 'max:120'],
            'prioridad' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:100'],
        ]));

        return $this->ver($regla);
    }

    public function archivar(Request $peticion, int $regla): Response
    {
        AdministrarReglasDeMaridaje::archivar($regla, Motivo::de($peticion));

        return response()->noContent();
    }

    public function reactivar(int $regla): Response
    {
        AdministrarReglasDeMaridaje::reactivar($regla);

        return response()->noContent();
    }

    public function delHistorial(int $local): JsonResponse
    {
        Local::query()->findOrFail($local);
        $filas = DB::table('sugerencia_cruzada as sugerencia')
            ->join('producto as plato', fn ($union) => $union->on('plato.tenant_id', 'sugerencia.tenant_id')->on('plato.id', 'sugerencia.producto_id'))
            ->join('producto as sugerido', fn ($union) => $union->on('sugerido.tenant_id', 'sugerencia.tenant_id')->on('sugerido.id', 'sugerencia.sugerir_producto_id'))
            ->where('sugerencia.tenant_id', Tenancy::actual())->where('sugerencia.local_id', $local)->where('sugerencia.fuente', 'historial')->where('sugerencia.vigente', true)
            ->orderByDesc('sugerencia.puntaje_bp')->orderBy('plato.nombre')->orderBy('sugerido.nombre')
            ->get(['sugerencia.producto_id', 'plato.nombre as plato', 'sugerencia.sugerir_producto_id', 'sugerido.nombre as sugerido', 'sugerencia.puntaje_bp', 'sugerencia.juntos', 'sugerencia.calculado_en']);

        return new JsonResponse([
            'calculado_en' => EnUtc::de($filas->max('calculado_en')),
            'dias' => config()->integer('comercial.dias_de_historial'),
            'ventas_como_minimo' => config()->integer('comercial.ventas_juntos_como_minimo'),
            'datos' => $filas->map(fn (object $fila): array => array_diff_key((array) $fila, ['calculado_en' => true]))->all(),
        ]);
    }

    /** @return array<string, mixed> */
    private static function presentar(ReglaDeMaridaje $regla): array
    {
        $platos = Producto::query()->findMany([$regla->producto_id, $regla->sugerir_producto_id])->pluck('nombre', 'id');

        return [
            ...$regla->makeHidden('tenant_id')->attributesToArray(),
            'plato' => $platos[$regla->producto_id], 'sugerido' => $platos[$regla->sugerir_producto_id],
        ];
    }
}
