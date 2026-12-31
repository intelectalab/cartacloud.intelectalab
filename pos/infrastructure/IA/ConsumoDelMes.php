<?php

namespace Pos\Infrastructure\IA;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class ConsumoDelMes
{
    private function __construct(private int $tenantId, public string $mes, private int $topeMc) {}

    public static function actual(): self
    {
        $empresa = DB::table('empresa')->where('id', Tenancy::actual())
            ->selectRaw("plan, date_trunc('month', now() at time zone zona_horaria)::date as mes")->firstOrFail();

        return new self(Tenancy::actual(), $empresa->mes, TopeDePlan::vigente($empresa->plan));
    }

    public function reservar(int $costoMc): bool
    {
        DB::table('ia_consumo_mes')->upsert(
            ['tenant_id' => $this->tenantId, 'mes' => $this->mes, 'tope_mc' => $this->topeMc],
            ['tenant_id', 'mes'],
            ['tope_mc'],
        );

        return $this->fila()->whereRaw('costo_mc + ? <= tope_mc', [$costoMc])->increment('costo_mc', $costoMc) === 1;
    }

    public function ajustar(int $reservadoMc, int $realMc): void
    {
        $this->fila()->increment('costo_mc', $realMc - $reservadoMc);
    }

    private function fila(): Builder
    {
        return DB::table('ia_consumo_mes')->where('tenant_id', $this->tenantId)->where('mes', $this->mes);
    }
}
