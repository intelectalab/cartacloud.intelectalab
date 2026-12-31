<?php

namespace Pos\Api\Interno;

use Core\Auth\Interno\EmpresasDelEquipo;
use Core\Auth\Interno\RegistroDelEquipo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Pos\Application\Empresas\NumerosDelMes;
use Pos\Application\Empresas\VigilarLocales;
use Pos\Application\Interno\AccionInterna;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Suscripcion\FichaDeEmpresa;
use stdClass;

final class VigilanciaController
{
    public function numeros(Request $peticion): JsonResponse
    {
        $peticion->validate(['mes' => ['nullable', 'date_format:Y-m']]);
        $mes = Carbon::parse(($peticion->string('mes')->value() ?: substr(Calendario::hoy(), 0, 7)).'-01');

        return new JsonResponse([
            'mes' => $mes->format('Y-m'),
            'actual' => NumerosDelMes::calcular($mes->toDateString()),
            'anterior' => NumerosDelMes::calcular($mes->copy()->subMonth()->toDateString()),
        ]);
    }

    public function alertas(): JsonResponse
    {
        $alertas = DB::table('alerta_local')->orderByRaw('atendida_en is not null')->orderByDesc('id')->limit(500)->get();
        $porEmpresa = $alertas->groupBy('empresa_id');
        $datos = EmpresasDelEquipo::enCada(function (int $id) use ($porEmpresa): array {
            $suyas = $porEmpresa->get($id);
            if ($suyas === null) {
                return [];
            }
            $empresa = FichaDeEmpresa::resumen();
            $locales = Local::query()->pluck('nombre', 'id');

            return $suyas->map(fn (stdClass $alerta): array => [
                'id' => $alerta->id, 'empresa_id' => $id, 'empresa' => $empresa['nombre_comercial'] ?? $empresa['razon_social'],
                'local' => $locales->get($alerta->local_id), 'tipo' => $alerta->tipo, 'ultimo_dia' => $alerta->ultimo_dia,
                'detectada_en' => self::momento($alerta->detectada_en), 'atendida_en' => self::momento($alerta->atendida_en),
                'atendida_por' => $alerta->atendida_por, 'nota' => $alerta->nota,
            ])->all();
        });

        return new JsonResponse(['datos' => collect($datos)->collapse()->sort(
            fn (array $a, array $b): int => [$a['atendida_en'] !== null, $b['id']] <=> [$b['atendida_en'] !== null, $a['id']],
        )->values()->all()]);
    }

    public function revisar(): JsonResponse
    {
        return new JsonResponse(['nuevas' => array_sum(EmpresasDelEquipo::enCada(fn (): int => VigilarLocales::revisar()))]);
    }

    public function atender(Request $peticion, int $alerta): Response
    {
        $peticion->validate(['nota' => ['required', 'string', 'max:500']]);
        DB::transaction(function () use ($peticion, $alerta): void {
            abort_unless(DB::table('alerta_local')->where('id', $alerta)->exists(), 404);
            $atendida = DB::table('alerta_local')->where('id', $alerta)->whereNull('atendida_en')->update([
                'atendida_en' => DB::raw('now()'), 'atendida_por' => RegistroDelEquipo::quien(), 'nota' => $peticion->string('nota')->value(),
            ]);
            if ($atendida === 1) {
                RegistroDelEquipo::anotar(AccionInterna::AtenderAlerta, "alerta:$alerta");
            }
        });

        return response()->noContent();
    }

    private static function momento(?string $fecha): ?string
    {
        return $fecha === null ? null : Carbon::parse($fecha)->toIso8601ZuluString();
    }
}
