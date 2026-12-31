<?php

namespace Pos\Application\Configuracion;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Configuracion\TasasDeLaEmpresa;
use Pos\Infrastructure\Costeo\Calendario;

final class RegistrarRegimen
{
    public static function desde(string $regimen, string $fecha): void
    {
        DB::transaction(function () use ($regimen, $fecha): void {
            $empresa = Empresa::query()->lockForUpdate()->findOrFail(Tenancy::actual());
            $anterior = TasasDeLaEmpresa::en($fecha)['regimen'];
            if ($anterior === $regimen) {
                throw Problema::de(CodigoDeError::DatosInvalidos, ['regimen' => 'Ese régimen ya rige en esa fecha.']);
            }
            if (! TasasDeLaEmpresa::hayTasa($regimen, $fecha)) {
                throw Problema::de(CodigoDeError::DatosInvalidos, ['vigente_desde' => 'Ese régimen no tiene una tasa para esa fecha. Elige una más reciente.']);
            }
            if (self::hayComprobantesDesde($fecha)) {
                throw Problema::de(CodigoDeError::DatosInvalidos, ['vigente_desde' => 'Ya hay comprobantes emitidos desde esa fecha. Elige una posterior al último.']);
            }
            DB::table('empresa_regimen')->upsert(
                ['tenant_id' => $empresa->id, 'regimen' => $regimen, 'vigente_desde' => $fecha, 'registrado_por' => PersonaActual::exigir()],
                ['tenant_id', 'vigente_desde'],
                ['regimen', 'registrado_por'],
            );
            Bitacora::registrar(AccionDeConfiguracion::RegistrarRegimen, 'empresa', $empresa->id, [
                'antes' => $anterior, 'despues' => $regimen, 'vigente_desde' => $fecha,
            ]);
        });
    }

    private static function hayComprobantesDesde(string $fecha): bool
    {
        return DB::table('comprobante')->where('tenant_id', Tenancy::actual())
            ->whereRaw("emitido_en >= (?::date::timestamp at time zone '".Calendario::ZONA."')", [$fecha])->exists();
    }
}
