<?php

namespace Pos\Application\Comprobantes;

use Core\Auth\Tenancy\Tenancy;
use Core\Sunat\Documentos\ResumenDiario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Comprobantes\EstadoDelComprobante;
use Pos\Infrastructure\Comprobantes\Baja;
use Pos\Infrastructure\Comprobantes\Comprobante;
use Pos\Infrastructure\Comprobantes\ItemDeResumen;
use Pos\Infrastructure\Comprobantes\Resumen;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Costeo\Calendario;

final readonly class PrepararResumenes
{
    public function preparar(): void
    {
        DB::transaction(function (): void {
            Empresa::query()->whereKey(Tenancy::actual())->lock('for no key update')->firstOrFail();
            if (Carbon::now(Calendario::ZONA)->format('H:i') >= config()->string('sunat.hora_del_resumen')) {
                $this->agrupar($this->porInformar(), ItemDeResumen::ADICIONAR);
            }
            $this->agrupar($this->porAnular(), ItemDeResumen::ANULAR);
        });
    }

    /** @return Collection<int, Comprobante> */
    private function porInformar(): Collection
    {
        $hoy = Carbon::now(Calendario::ZONA)->startOfDay()->utc()->toIso8601String();
        $deBoleta = fn (Builder $filas) => $filas->where('tipo', Comprobante::BOLETA)->orWhereExists(
            fn ($original) => $original->from('comprobante', 'original')->whereColumn('original.tenant_id', 'comprobante.tenant_id')
                ->whereColumn('original.id', 'comprobante.modifica_id')->where('original.tipo', Comprobante::BOLETA)
                ->where(fn ($listo) => $listo->whereIn('original.estado', [EstadoDelComprobante::Aceptado->value, EstadoDelComprobante::Observado->value])
                    ->orWhere(fn ($junto) => $junto->where('original.estado', EstadoDelComprobante::Emitido->value)->whereNull('original.envio_detenido')
                        ->whereColumn('original.local_id', 'comprobante.local_id')
                        ->whereRaw("(original.emitido_en at time zone 'America/Lima')::date = (comprobante.emitido_en at time zone 'America/Lima')::date"))),
        );

        return Comprobante::query()->where('estado', EstadoDelComprobante::Emitido->value)->whereNull('envio_detenido')->whereNotNull('hash')->where('emitido_en', '<', $hoy)
            ->where($deBoleta)
            ->whereNotIn('id', ItemDeResumen::query()->select('comprobante_id')->where('condicion', ItemDeResumen::ADICIONAR)
                ->whereIn('resumen_id', Resumen::query()->select('id')->whereIn('estado', ['generado', 'enviado'])))
            ->orderBy('emitido_en')->orderBy('tipo')->orderBy('correlativo')->limit(ResumenDiario::MAXIMO_DE_LINEAS)->lockForUpdate()->get();
    }

    /** @return Collection<int, Comprobante> */
    private function porAnular(): Collection
    {
        return Comprobante::query()->whereIn('estado', [EstadoDelComprobante::Aceptado->value, EstadoDelComprobante::Observado->value])
            ->whereIn('id', Baja::query()->select('comprobante_id')->where('estado', 'generada')->whereNull('resumen_id'))
            ->orderBy('emitido_en')->orderBy('tipo')->orderBy('correlativo')->limit(ResumenDiario::MAXIMO_DE_LINEAS)->lockForUpdate()->get()
            ->filter(fn (Comprobante $comprobante): bool => $comprobante->vaEnResumen())->values();
    }

    /** @param  Collection<int, Comprobante>  $comprobantes */
    private function agrupar(Collection $comprobantes, string $condicion): void
    {
        foreach ($comprobantes->groupBy(fn (Comprobante $comprobante): string => "$comprobante->local_id {$comprobante->fecha()}") as $grupo) {
            $primero = $grupo->firstOrFail();
            $hoy = Calendario::hoy();
            $correlativo = 1 + (int) Resumen::query()->where(fn (Builder $filas) => $filas->where('generado_el', $hoy)->orWhere('fecha_emision', $primero->fecha()))->max('correlativo');
            $resumen = Resumen::query()->create([
                'local_id' => $primero->local_id, 'fecha_emision' => $primero->fecha(), 'generado_el' => $hoy, 'correlativo' => $correlativo,
            ]);
            foreach ($grupo as $comprobante) {
                ItemDeResumen::query()->create(['resumen_id' => $resumen->id, 'comprobante_id' => $comprobante->id, 'condicion' => $condicion]);
            }
            if ($condicion === ItemDeResumen::ANULAR) {
                Baja::query()->whereIn('comprobante_id', $grupo->pluck('id'))->where('estado', 'generada')->update(['resumen_id' => $resumen->id]);
            }
        }
    }
}
