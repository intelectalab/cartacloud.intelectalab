<?php

namespace Core\Auth\Tenancy;

use Illuminate\Database\Eloquent\Model;

/** @mixin Model */
trait PerteneceATenant
{
    public static function bootPerteneceATenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::saving(function (Model $modelo): void {
            $actual = Tenancy::actual();
            if (! $modelo->exists && $modelo->getAttribute('tenant_id') === null) {
                $modelo->setAttribute('tenant_id', $actual);
            }

            $empresas = [$modelo->getAttribute('tenant_id')];
            if ($modelo->exists) {
                $empresas[] = $modelo->getRawOriginal('tenant_id');
            }
            foreach ($empresas as $empresa) {
                if ((int) $empresa !== $actual) {
                    throw new TenantAjeno;
                }
            }
        });
    }
}
