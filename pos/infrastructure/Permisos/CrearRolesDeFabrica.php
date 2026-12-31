<?php

namespace Pos\Infrastructure\Permisos;

use Core\Auth\Tenancy\EmpresaCreada;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\RolDeFabrica;

final readonly class CrearRolesDeFabrica
{
    public function __construct(private RolesGuardados $roles) {}

    public function handle(EmpresaCreada $evento): void
    {
        Tenancy::ejecutarComo($evento->tenantId, fn () => DB::transaction(function (): void {
            foreach (RolDeFabrica::cases() as $rol) {
                $this->roles->crear($rol->value, $rol->capacidades(), $rol->topes(), null, deFabrica: true);
            }
        }));
    }
}
