<?php

namespace Core\Auth\Empresas;

use Closure;
use Core\Auth\Tenancy\EmpresaCreada;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;

final class AltaDeEmpresa
{
    /**
     * @template T
     *
     * @param  Closure(): T  $completar
     * @return T
     */
    public static function crear(string $ruc, string $razonSocial, string $plan, Closure $completar): mixed
    {
        $habitual = DB::getDefaultConnection();
        DB::setDefaultConnection('dueno');
        try {
            return DB::transaction(function () use ($ruc, $razonSocial, $plan, $completar): mixed {
                $id = DB::table('empresa')->insertGetId([
                    'core_tenant_id' => DB::raw("nextval('nucleo.tenant_seq')"),
                    'ruc' => $ruc, 'razon_social' => $razonSocial, 'plan' => $plan,
                ]);
                Tenancy::fijar($id);
                event(new EmpresaCreada($id));

                return $completar();
            });
        } finally {
            Tenancy::olvidar();
            DB::setDefaultConnection($habitual);
        }
    }
}
