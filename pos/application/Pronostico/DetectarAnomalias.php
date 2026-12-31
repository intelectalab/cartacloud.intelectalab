<?php

namespace Pos\Application\Pronostico;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Pronostico\Anomalia;
use Pos\Domain\Pronostico\BuscadorDeAnomalias;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Pronostico\AnomaliaGuardada;
use Pos\Infrastructure\Pronostico\VentasPorHora;

final class DetectarAnomalias
{
    public static function enLocal(int $localId): void
    {
        $hoy = CarbonImmutable::parse(Calendario::diaOperativo($localId));
        $historia = VentasPorHora::historia($localId, $hoy->toDateString());
        $buscador = new BuscadorDeAnomalias($historia, VentasPorHora::anulados($localId, $historia->desde, $historia->hoy));
        $dias = array_map(fn (int $atras): string => $hoy->subDays($atras)->toDateString(), range(1, config()->integer('pronostico.dias_que_se_revisan')));
        $halladas = array_merge(...array_map($buscador->en(...), $dias));

        DB::transaction(function () use ($localId, $dias, $halladas): void {
            $vigentes = array_map(fn (Anomalia $anomalia): int => self::guardar($localId, $anomalia), $halladas);
            AnomaliaGuardada::query()->where('local_id', $localId)->whereIn('dia_operativo', $dias)->whereNull('descartada_en')
                ->whereNotIn('id', $vigentes)->update(['descartada_en' => DB::raw('now()')]);
        });
    }

    private static function guardar(int $localId, Anomalia $anomalia): int
    {
        return AnomaliaGuardada::query()->updateOrCreate(
            ['local_id' => $localId, 'dia_operativo' => $anomalia->dia, 'tipo' => $anomalia->tipo->value],
            ['detalle' => ['valor' => $anomalia->valor, 'habitual' => $anomalia->habitual], 'severidad' => $anomalia->tipo->severidad(), 'descartada_en' => null],
        )->id;
    }
}
