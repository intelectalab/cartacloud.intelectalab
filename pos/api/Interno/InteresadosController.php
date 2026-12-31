<?php

namespace Pos\Api\Interno;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Pos\Api\Busqueda;
use Pos\Application\Sitio\AtenderProspecto;
use Pos\Infrastructure\Sitio\Prospecto;

final class InteresadosController
{
    private const string ESTADOS = 'nuevo,contactado,demo,cliente,perdido';

    public function listar(Request $peticion): JsonResponse
    {
        $peticion->validate(['estado' => ['nullable', 'string', 'in:'.self::ESTADOS], 'origen' => ['nullable', 'string', 'max:60']]);
        $consulta = Prospecto::query();
        foreach (['estado', 'origen'] as $filtro) {
            if ($peticion->filled($filtro)) {
                $consulta->where($filtro, $peticion->string($filtro)->value());
            }
        }
        Busqueda::aplicar($peticion, $consulta, ['nombre', 'telefono', 'local_nombre', 'tipo_negocio']);

        return Pagina::de($peticion, $consulta, new Orden('interesados', ['id' => 'desc']), self::presentar(...));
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
