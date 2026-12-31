<?php

namespace Pos\Application\Pronostico;

use Carbon\CarbonImmutable;
use Pos\Domain\Caja\DiaOperativo;
use Pos\Domain\Pronostico\DotacionSugerida;
use Pos\Domain\Pronostico\VentaPrevista;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Personal\MarcasDelPeriodo;
use Pos\Infrastructure\Personal\TurnoPersonal;
use Pos\Infrastructure\Pronostico\VentasPorHora;

final class SugerirDotacion
{
    private const int HORAS_DEL_DIA = 24;

    /** @return array<string, mixed> */
    public static function ver(int $localId): array
    {
        if (! PlanConPronostico::loIncluye()) {
            return ['estado' => 'no_incluido', 'dias_que_faltan' => null, 'dias' => []];
        }
        $pronostico = PronosticarLocal::dias($localId);
        if ($pronostico['previstos'] === []) {
            return ['estado' => 'faltan_ventas', 'dias_que_faltan' => $pronostico['faltan'], 'dias' => []];
        }
        $dotacion = self::rendimiento($localId);
        if ($dotacion->diasQueFaltan() > 0) {
            return ['estado' => 'faltan_marcas', 'dias_que_faltan' => $dotacion->diasQueFaltan(), 'dias' => []];
        }
        $programados = self::programados($localId, $pronostico['desde'], $pronostico['hasta']);

        return ['estado' => 'listo', 'dias_que_faltan' => 0, 'dias' => array_map(fn (VentaPrevista $dia): array => [
            'fecha' => $dia->dia,
            'franjas' => array_map(fn ($franja): array => [
                'hora' => $franja->hora,
                'sugeridas' => $dotacion->personasPara($franja->cuentas),
                'programadas' => $programados[$dia->dia][$franja->hora] ?? 0,
            ], $dia->franjas),
        ], $pronostico['previstos'])];
    }

    private static function rendimiento(int $localId): DotacionSugerida
    {
        $local = Local::query()->findOrFail($localId);
        $hoy = Calendario::diaOperativo($localId);
        $desde = CarbonImmutable::parse($hoy)->subDays(config()->integer('pronostico.dias_de_personal'))->toDateString();
        $segundos = [];
        foreach (MarcasDelPeriodo::de($local, $desde, CarbonImmutable::parse($hoy)->subDay()->toDateString())->horas as $persona) {
            foreach ($persona->tramos as $tramo) {
                $dia = DiaOperativo::de($tramo->entrada->ocurridoEn, Calendario::ZONA, $local->hora_corte);
                $segundos[$dia] = ($segundos[$dia] ?? 0) + $tramo->segundos;
            }
        }
        $historia = VentasPorHora::historia($localId, $hoy);
        $cuentas = [];
        foreach (array_keys($segundos) as $dia) {
            $cuentas[$dia] = $historia->cuentasDel($dia);
        }

        return DotacionSugerida::desde($segundos, $cuentas);
    }

    /** @return array<string, array<int, int>> */
    private static function programados(int $localId, string $desde, string $hasta): array
    {
        $personas = [];
        $turnos = TurnoPersonal::query()->where('local_id', $localId)->whereNull('anulado_en')->whereBetween('fecha', [$desde, $hasta])->get();
        foreach ($turnos as $turno) {
            $inicio = (int) substr($turno->inicio, 0, 2);
            $horas = intdiv((int) substr($turno->inicio, 3, 2) * 60 + $turno->programado()->segundos + 3599, 3600);
            foreach (range(0, max(0, $horas - 1)) as $avance) {
                $hora = ($inicio + $avance) % self::HORAS_DEL_DIA;
                $personas[$turno->fecha][$hora][$turno->usuario_id] = true;
            }
        }

        return array_map(fn (array $horas): array => array_map(count(...), $horas), $personas);
    }
}
