<?php

namespace Pos\Application\Empresas;

use Core\Auth\Interno\EquipoInterno;
use Core\Auth\Tenancy\Tenancy;
use Core\Billing\Suscripcion;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Suscripcion\LocalSinFacturar;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Suscripcion\Facturacion;
use Pos\Infrastructure\Suscripcion\Feriado;

final class VigilarLocales
{
    private const string TIPO = 'sin_facturar_3_dias';

    public static function revisar(): int
    {
        $abiertas = 0;
        $vigilar = Suscripcion::estado()->permiteGuardar();
        foreach (Local::query()->orderBy('id')->get() as $local) {
            $ultimo = Facturacion::ultimoDia($local->id);
            $falta = $vigilar && $local->activo && self::dejoDeFacturar($local->id, $ultimo);
            $abiertas += EquipoInterno::ejecutar(fn (): int => $falta ? self::abrir($local->id, (string) $ultimo) : self::cerrar($local->id, $vigilar && $local->activo));
        }

        return $abiertas;
    }

    public static function hayAlguno(): bool
    {
        return Local::query()->where('activo', true)->pluck('id')
            ->contains(fn (int $localId): bool => self::dejoDeFacturar($localId, Facturacion::ultimoDia($localId)));
    }

    private static function dejoDeFacturar(int $localId, ?string $ultimoDia): bool
    {
        $hoy = Calendario::diaOperativo($localId);

        return $ultimoDia !== null
            && LocalSinFacturar::dias($ultimoDia, $hoy, array_keys(Feriado::entre($ultimoDia, $hoy))) >= config()->integer('suscripcion.dias_sin_facturar');
    }

    private static function abrir(int $localId, string $ultimoDia): int
    {
        $yaAvisada = DB::table('alerta_local')->where('local_id', $localId)->where('tipo', self::TIPO)->where('ultimo_dia', $ultimoDia)->exists();

        return $yaAvisada ? 0 : DB::table('alerta_local')->insertOrIgnore([
            'empresa_id' => Tenancy::actual(), 'local_id' => $localId, 'tipo' => self::TIPO, 'ultimo_dia' => $ultimoDia,
        ]);
    }

    private static function cerrar(int $localId, bool $sigueVigilado): int
    {
        DB::table('alerta_local')->where('local_id', $localId)->where('tipo', self::TIPO)->whereNull('atendida_en')->update([
            'atendida_en' => DB::raw('now()'), 'atendida_por' => 'Sistema',
            'nota' => $sigueVigilado ? 'El local volvió a facturar.' : 'El local ya no se vigila.',
        ]);

        return 0;
    }
}
