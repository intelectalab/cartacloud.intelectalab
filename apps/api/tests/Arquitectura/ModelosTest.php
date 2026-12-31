<?php

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Tests\Arquitectura\ClasesDelCodigo;
use Tests\Base\Catalogo;

function modelosSinTenant(array $carpetas): array
{
    $modelos = array_filter(
        ClasesDelCodigo::concretas($carpetas, Model::class),
        fn (ReflectionClass $clase) => ! in_array(PerteneceATenant::class, class_uses_recursive($clase->getName()), true)
            && ! in_array($clase->newInstance()->getTable(), [...Catalogo::TABLAS_SIN_TENANT, ...Catalogo::TABLAS_DE_ACCESO], true),
    );

    return array_values(array_map(fn (ReflectionClass $clase) => $clase->getShortName(), $modelos));
}

it('todo modelo de una tabla con tenant_id usa PerteneceATenant', function () {
    expect(modelosSinTenant(ClasesDelCodigo::carpetasReales()))->toBe([]);
});

it('rechaza un modelo de negocio sin PerteneceATenant y acepta los demás', function () {
    expect(modelosSinTenant([base_path('tests/Violaciones/Modelos'), base_path('tests/Aislamiento/Modelos')]))
        ->toBe(['ModeloHeredadoSinTenant', 'ModeloSinTenant']);
});
