<?php

namespace Core\Auth\Tenancy;

use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** @mixin Command */
trait RecorreTenants
{
    /** @param  Closure(): mixed  $accion */
    protected function porCadaTenant(Closure $accion): void
    {
        foreach ($this->tenantsPorRecorrer() as $tenantId) {
            Tenancy::ejecutarComo($tenantId, $accion);
        }
    }

    /** @return list<int> */
    private function tenantsPorRecorrer(): array
    {
        $existentes = array_map(
            fn (mixed $id): int => (int) $id,
            array_values(DB::query()->fromRaw('tenants_existentes() as t(id)')->pluck('id')->all()),
        );
        if (! $this->input->hasParameterOption('--tenant')) {
            return $existentes;
        }

        $pedido = $this->option('tenant');
        $elegidos = array_values(array_filter($existentes, fn (int $id) => (string) $id === $pedido));
        if ($elegidos === []) {
            $this->fail('La empresa indicada en --tenant no existe. Revisa su identificador.');
        }

        return $elegidos;
    }
}
