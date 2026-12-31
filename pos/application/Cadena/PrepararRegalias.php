<?php

namespace Pos\Application\Cadena;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Core\Auth\PersonaActual;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Cadena\CalculoDeRegalia;
use Pos\Domain\Cadena\MesDeRegalia;
use Pos\Infrastructure\Cadena\PuertaDeLaRed;
use Pos\Infrastructure\Cadena\Red;
use Pos\Infrastructure\Cadena\RegaliaPreparada;
use Pos\Infrastructure\Costeo\Calendario;

final class PrepararRegalias
{
    public static function mes(Red $red, string $mes): MesDeRegalia
    {
        return MesDeRegalia::de($mes, $red->desde)
            ?? throw Problema::de(CodigoDeError::DatosInvalidos, ['mes' => 'La franquicia empezó después de ese mes.']);
    }

    public static function calcular(Red $red, MesDeRegalia $mes): CalculoDeRegalia
    {
        $ventas = PuertaDeLaRed::ventasDe($red, $mes->desde, $mes->hasta) ?? throw ErrorDeCadena::NoComparteVentas->problema();

        return new CalculoDeRegalia($ventas->ventaNetaCent, $red->regalia_bp, $red->marketing_bp);
    }

    public static function preparar(int $redId, string $mes, int $ventaRevisadaCent): RegaliaPreparada
    {
        return DB::transaction(function () use ($redId, $mes, $ventaRevisadaCent): RegaliaPreparada {
            $red = AdministrarRed::vigente($redId);
            $periodo = self::mes($red, $mes);
            if (! $periodo->termino(Calendario::hoy())) {
                throw ErrorDeCadena::MesSinTerminar->problema();
            }
            if (RegaliaPreparada::query()->where('red_id', $redId)->whereNull('anulada_en')->where('desde', '<=', $periodo->hasta)->where('hasta', '>=', $periodo->desde)->exists()) {
                throw ErrorDeCadena::RegaliaPreparada->problema();
            }
            $calculo = self::calcular($red, $periodo);
            if ($calculo->ventaNetaCent !== $ventaRevisadaCent) {
                throw ErrorDeCadena::VentasCambiaron->problema(['venta_neta_cent' => $calculo->ventaNetaCent]);
            }
            $regalia = RegaliaPreparada::query()->create([
                'red_id' => $redId, 'desde' => $periodo->desde, 'hasta' => $periodo->hasta, 'venta_neta_cent' => $calculo->ventaNetaCent,
                'regalia_bp' => $calculo->regaliaBp, 'marketing_bp' => $calculo->marketingBp,
                'regalia_cent' => $calculo->regaliaCent, 'marketing_cent' => $calculo->marketingCent,
                'ruc' => $red->ruc, 'razon_social' => $red->razon_social, 'preparada_por' => PersonaActual::exigir(),
            ]);
            Bitacora::registrar(AccionDeCadena::PrepararRegalia, 'regalia', $regalia->id, [
                'nombre' => $red->nombre, 'desde' => $periodo->desde, 'hasta' => $periodo->hasta, 'venta_neta_cent' => $calculo->ventaNetaCent, 'total_cent' => $calculo->totalCent,
            ]);

            return $regalia->refresh();
        });
    }

    public static function anular(int $id, string $motivo): void
    {
        DB::transaction(function () use ($id, $motivo): void {
            $regalia = RegaliaPreparada::query()->lockForUpdate()->findOrFail($id);
            if ($regalia->comprobante_id !== null) {
                throw ErrorDeCadena::RegaliaFacturada->problema();
            }
            if ($regalia->anulada_en === null) {
                RegaliaPreparada::query()->whereKey($id)->update(['anulada_en' => DB::raw('now()'), 'anulada_por' => PersonaActual::exigir(), 'anulada_motivo' => $motivo]);
                Bitacora::registrar(AccionDeCadena::AnularRegalia, 'regalia', $id, ['motivo' => $motivo]);
            }
        });
    }
}
