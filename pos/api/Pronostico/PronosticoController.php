<?php

namespace Pos\Api\Pronostico;

use Carbon\CarbonImmutable;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\PersonaActual;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Pos\Application\Pronostico\PlanConPronostico;
use Pos\Application\Pronostico\PronosticarLocal;
use Pos\Application\Pronostico\ResumirDia;
use Pos\Application\Pronostico\SugerirDotacion;
use Pos\Infrastructure\Pronostico\AnomaliaGuardada;

final class PronosticoController
{
    private const int DIAS_A_LA_VISTA = 30;

    public function pronostico(Request $peticion): JsonResponse
    {
        return new JsonResponse(PronosticarLocal::ver($peticion->integer('local_id')));
    }

    public function dotacion(Request $peticion): JsonResponse
    {
        return new JsonResponse(SugerirDotacion::ver($peticion->integer('local_id')));
    }

    public function anomalias(Request $peticion): JsonResponse
    {
        $anomalias = AnomaliaGuardada::query()->where('local_id', $peticion->integer('local_id'))->whereNull('descartada_en')
            ->where('dia_operativo', '>=', CarbonImmutable::now()->subDays(self::DIAS_A_LA_VISTA)->toDateString())
            ->orderByRaw('vista_en is not null')->orderByDesc('dia_operativo')->orderBy('id')->get();

        return new JsonResponse([
            'estado' => PlanConPronostico::loIncluye() ? 'listo' : 'no_incluido',
            'datos' => $anomalias->map(fn (AnomaliaGuardada $anomalia): array => [
                'id' => $anomalia->id, 'tipo' => $anomalia->tipo, 'severidad' => $anomalia->severidad, 'dia' => $anomalia->dia_operativo,
                'valor' => $anomalia->detalle['valor'], 'habitual' => $anomalia->detalle['habitual'], 'vista' => $anomalia->vista_en !== null,
            ])->all(),
        ]);
    }

    public function marcarVista(int $anomalia): Response
    {
        AnomaliaGuardada::query()->whereKey($anomalia)->whereNull('vista_en')->update(['vista_en' => DB::raw('now()'), 'vista_por' => PersonaActual::exigir()]);

        return response()->noContent();
    }

    public function resumen(Request $peticion): JsonResponse
    {
        $peticion->validate(['dia' => ['nullable', 'date_format:Y-m-d']]);
        $ayer = ResumirDia::ayer();
        $dia = $peticion->filled('dia') ? $peticion->string('dia')->value() : $ayer;
        if ($dia > $ayer) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['dia' => 'Elige un día que ya haya terminado.']);
        }

        return new JsonResponse(['dia' => $dia, ...ResumirDia::ver($dia)]);
    }
}
