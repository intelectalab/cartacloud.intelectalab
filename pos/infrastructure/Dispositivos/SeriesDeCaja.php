<?php

namespace Pos\Infrastructure\Dispositivos;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Pos\Domain\Comprobantes\NumeracionDeSeries;
use Pos\Infrastructure\Configuracion\Empresa;

final class SeriesDeCaja
{
    /** @return Collection<int, Serie> */
    public function activas(int $cajaId): Collection
    {
        return Serie::query()->where('caja_id', $cajaId)->where('estado', 'activa')->orderBy('serie')->get();
    }

    /** @return list<string> */
    public function asignar(int $cajaId): array
    {
        Empresa::query()->whereKey(Tenancy::actual())->lock('for no key update')->firstOrFail();
        /** @var array<string, string> $letras */
        $letras = config()->array('dispositivos.letras_de_serie');
        $nuevas = NumeracionDeSeries::siguientes($letras, array_values(Serie::query()->pluck('serie')->all()));
        foreach ($nuevas as $tipo => $serie) {
            Serie::query()->create(['caja_id' => $cajaId, 'tipo' => (string) $tipo, 'serie' => $serie]);
        }
        sort($nuevas);

        return $nuevas;
    }

    /** @return list<string> */
    public function congelar(int $cajaId, string $motivo): array
    {
        $activas = $this->activas($cajaId);
        foreach ($activas as $serie) {
            Serie::query()->whereKey($serie->id)->update(['estado' => 'congelada', 'congelada_en' => Carbon::now('UTC')->format('Y-m-d H:i:s.uP'), 'congelada_motivo' => $motivo]);
            Hueco::query()->create(['serie_id' => $serie->id, 'desde_correlativo' => $serie->ultimo_correlativo_recibido + 1, 'causa' => $motivo]);
        }

        return array_values($activas->pluck('serie')->all());
    }

    public function avanzar(Serie $serie, int $correlativo): void
    {
        Serie::query()->whereKey($serie->id)->where('ultimo_correlativo_recibido', '<', $correlativo)->update(['ultimo_correlativo_recibido' => $correlativo]);
        Hueco::query()->where('serie_id', $serie->id)->whereNull('hasta_correlativo')->where('desde_correlativo', '<=', $correlativo)
            ->update(['desde_correlativo' => $correlativo + 1]);
    }
}
