<?php

namespace Pos\Infrastructure\IA;

use Illuminate\Support\Facades\DB;

final class TopeDePlan
{
    public static function vigente(string $plan): int
    {
        return (int) DB::table('nucleo.ia_tope_plan')->where('plan', $plan)->orderByDesc('id')->value('tope_mc');
    }

    public static function cambiar(string $plan, int $topeMc): void
    {
        DB::table('nucleo.ia_tope_plan')->insert(['plan' => $plan, 'tope_mc' => $topeMc]);
    }
}
