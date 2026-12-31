<?php

namespace Pos\Api\Interno;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Pos\Api\Busqueda;
use Pos\Application\Sitio\AtenderProspecto;
use Pos\Application\Sitio\DescargarInteresados;
use Pos\Infrastructure\Sitio\CifrasDeInteresados;
use Pos\Infrastructure\Sitio\FiltroDeInteresados;
use Pos\Infrastructure\Sitio\Prospecto;

final class InteresadosController
{
    private const string ESTADOS = 'nuevo,contactado,demo,cliente,perdido';

    private const int POR_ETAPA = 30;

    public function listar(Request $peticion): JsonResponse
    {
        return Pagina::de($peticion, self::filtrados($peticion), new Orden('interesados', ['id' => 'desc']), self::presentar(...));
    }

    public function tablero(Request $peticion): JsonResponse
    {
        $etapas = [];
        foreach (explode(',', self::ESTADOS) as $estado) {
            $consulta = self::filtrados($peticion)->where('estado', $estado);
            $etapas[] = [
                'estado' => $estado,
                'total' => $consulta->count(),
                'datos' => $consulta->orderByRaw('proximo_contacto asc nulls last')->orderByDesc('id')->limit(self::POR_ETAPA)->get()->map(self::presentar(...))->all(),
            ];
        }

        return new JsonResponse(['etapas' => $etapas]);
    }

    public function resumen(): JsonResponse
    {
        return new JsonResponse([
            'cifras' => CifrasDeInteresados::ver(),
            'origenes' => CifrasDeInteresados::cuantosPor('origen'),
            'planes' => CifrasDeInteresados::cuantosPor('plan_interes'),
        ]);
    }

    public function descargar(Request $peticion): Response
    {
        $csv = DescargarInteresados::crear(self::filtrados($peticion), self::filtros($peticion));

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="interesados-'.now('America/Lima')->format('Y-m-d').'.csv"',
        ]);
    }

    public function ver(int $prospecto): JsonResponse
    {
        return self::ficha(Prospecto::query()->findOrFail($prospecto));
    }

    public function atender(Request $peticion, int $prospecto): JsonResponse
    {
        return self::ficha(AtenderProspecto::aplicar($prospecto, $peticion->validate([
            'estado' => ['sometimes', 'required', 'string', 'in:'.self::ESTADOS],
            'motivo_perdida' => ['sometimes', 'nullable', 'string', 'in:precio,falta_funcion,se_quedo_con_su_sistema,no_contesto,cerro_local,otro'],
            'proximo_contacto' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'nota' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ])));
    }

    /** @return Builder<Prospecto> */
    private static function filtrados(Request $peticion): Builder
    {
        $consulta = FiltroDeInteresados::consulta(self::filtros($peticion));
        Busqueda::aplicar($peticion, $consulta, ['nombre', 'telefono', 'local_nombre', 'tipo_negocio']);

        return $consulta;
    }

    /** @return array<string, string> */
    private static function filtros(Request $peticion): array
    {
        $datos = $peticion->validate([
            'estado' => ['nullable', 'string', 'in:'.self::ESTADOS],
            'origen' => ['nullable', 'string', 'max:60'],
            'plan' => ['nullable', 'string', 'max:60'],
            'locales' => ['nullable', 'string', 'in:1,2-4,5+,aun_no'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'contacto_desde' => ['nullable', 'date_format:Y-m-d'],
            'contacto_hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:contacto_desde'],
            'por_contactar' => ['nullable', 'string', 'in:si'],
            'q' => ['nullable', 'string', 'max:200'],
        ]);

        return array_map(strval(...), array_filter($datos, fn (mixed $valor): bool => is_string($valor) && $valor !== ''));
    }

    private static function ficha(Prospecto $prospecto): JsonResponse
    {
        return new JsonResponse([...self::presentar($prospecto), 'notas' => DB::table('prospecto_nota')->where('prospecto_id', $prospecto->id)
            ->orderByDesc('id')->get(['id', 'autor', 'texto', 'estado_nuevo', 'creado_en'])
            ->map(fn (object $nota): array => [...(array) $nota, 'creado_en' => Carbon::parse($nota->creado_en)->toIso8601ZuluString()])->all()]);
    }

    /** @return array<string, mixed> */
    private static function presentar(Prospecto $prospecto): array
    {
        return [
            ...$prospecto->only([
                'id', 'nombre', 'telefono', 'correo', 'local_nombre', 'locales', 'tipo_negocio', 'sistema_actual', 'plan_interes', 'mensaje',
                'origen', 'pagina_origen', 'consentimiento_marketing', 'estado', 'motivo_perdida', 'proximo_contacto',
            ]),
            'creado_en' => Carbon::parse($prospecto->creado_en)->toIso8601ZuluString(),
        ];
    }
}
