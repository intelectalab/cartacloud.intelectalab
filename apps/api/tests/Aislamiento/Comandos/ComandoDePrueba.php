<?php

namespace Tests\Aislamiento\Comandos;

use Core\Auth\Tenancy\RecorreTenants;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ComandoDePrueba extends Command
{
    use RecorreTenants;

    protected $signature = 'prueba:recorrer {--tenant=}';

    /** @var array<int, list<int>> */
    public array $vistos = [];

    public function handle(): void
    {
        $this->porCadaTenant(function (): void {
            $this->vistos[Tenancy::actual()] = array_column(DB::select('select id from local'), 'id');
        });
    }
}
