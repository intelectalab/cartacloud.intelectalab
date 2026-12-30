<?php

namespace Tests\Aislamiento\Trabajos;

use Core\Auth\Tenancy\Tenancy;
use Core\Auth\Tenancy\TrabajoDeTenant;
use DomainException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

final class TrabajoDePrueba implements ShouldQueue
{
    use Dispatchable, Queueable, TrabajoDeTenant;

    /** @var list<array{int, list<int>}> */
    public static array $vistos = [];

    public function __construct(public bool $falla = false) {}

    public function handle(): void
    {
        self::$vistos[] = [Tenancy::actual(), array_column(DB::select('select id from local'), 'id')];

        if ($this->falla) {
            throw new DomainException('falla');
        }
    }
}
