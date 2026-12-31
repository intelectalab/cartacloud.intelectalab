<?php

namespace Pos\Application\Empresas;

use Core\Auth\Interno\EmpresasDelEquipo;
use Pos\Domain\Reportes\Proporcion;
use Pos\Infrastructure\Suscripcion\NumerosDeEmpresa;

final class NumerosDelMes
{
    /** @return array<string, int|null> */
    public static function calcular(string $primerDia): array
    {
        $empresas = EmpresasDelEquipo::enCada(fn (): NumerosDeEmpresa => NumerosDeEmpresa::delMes($primerDia));
        $pagan = array_filter($empresas, fn (NumerosDeEmpresa $empresa): bool => $empresa->paga);
        $arranques = array_filter(array_column($empresas, 'puestaEnMarcha'), is_int(...));

        return [
            'locales_activos' => array_sum(array_column($empresas, 'activos')),
            'ingreso_mensual_cent' => array_sum(array_column($pagan, 'mensualidadCent')),
            'empresas_sin_mensualidad' => count(array_filter($pagan, fn (NumerosDeEmpresa $empresa): bool => $empresa->mensualidadCent === null)),
            'locales_que_se_fueron' => array_sum(array_column($empresas, 'seFueron')),
            'dias_de_puesta_en_marcha' => Proporcion::promedio(array_sum($arranques), count($arranques)),
            'locales_con_costeo' => array_sum(array_column($empresas, 'conCosteo')),
            'comprobantes_rechazados' => array_sum(array_column($empresas, 'rechazados')),
        ];
    }
}
