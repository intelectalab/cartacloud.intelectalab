<?php

namespace Pos\Infrastructure\Personal;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Pos\Domain\Personal\HorasDePersona;
use Pos\Domain\Personal\HorasTrabajadas;
use Pos\Domain\Personal\Marcacion;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Permisos\Local;

final readonly class MarcasDelPeriodo
{
    private const string MARGEN = '2 days';

    /**
     * @param  list<HorasDePersona>  $horas
     * @param  list<string>  $sinPareja
     */
    private function __construct(public array $horas, public array $sinPareja) {}

    public static function de(Local $local, string $desde, string $hasta): self
    {
        $ids = [];
        $marcas = [];
        $guardadas = MarcacionGuardada::query()->where('local_id', $local->id)->whereNull('anulada_en')
            ->where('ocurrido_en', '>=', new DateTimeImmutable("$desde 00:00 UTC -".self::MARGEN))
            ->where('ocurrido_en', '<', new DateTimeImmutable("$hasta 24:00 UTC +".self::MARGEN))
            ->orderBy('ocurrido_en')->get();
        foreach ($guardadas as $guardada) {
            $marca = new Marcacion($guardada->usuario_id, $guardada->tipo, $guardada->ocurrido_en);
            $ids[spl_object_id($marca)] = $guardada->id;
            $marcas[] = $marca;
        }
        $horas = HorasTrabajadas::delPeriodo($marcas, $desde, $hasta, Calendario::ZONA, $local->hora_corte);
        $solas = array_merge(...array_map(fn (HorasDePersona $persona): array => $persona->sinPareja, $horas));

        return new self($horas, array_map(fn (Marcacion $marca): string => $ids[spl_object_id($marca)], $solas));
    }

    /** @return Builder<MarcacionGuardada> */
    public static function listado(?int $localId, string $desde, string $hasta): Builder
    {
        return MarcacionGuardada::query()->whereNull('anulada_en')
            ->join('local', fn ($union) => $union->on('local.tenant_id', 'marcacion.tenant_id')->on('local.id', 'marcacion.local_id'))
            ->when($localId !== null, fn ($marcas) => $marcas->where('marcacion.local_id', $localId))
            ->whereRaw('((marcacion.ocurrido_en at time zone ?) - local.hora_corte)::date between ? and ?', [Calendario::ZONA, $desde, $hasta]);
    }
}
