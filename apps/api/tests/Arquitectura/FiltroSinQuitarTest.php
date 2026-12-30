<?php

use Tests\Arquitectura\FiltroQuitado;

it('el código no quita el filtro ni usa la conexión del dueño', function () {
    expect(FiltroQuitado::enCarpetas([dirname(base_path(), 2).'/pos', app_path()]))->toBe([]);
});

it('rechaza el ejemplo que lo incumple', function () {
    expect(FiltroQuitado::enCarpetas([base_path('tests/Violaciones/Filtro')]))
        ->toBe(['QuitaElFiltro.php:13', 'QuitaElFiltro.php:18']);
});

it('rechaza', function (string $expresion) {
    expect(FiltroQuitado::enCodigo("<?php\nuse Core\Auth\Tenancy\TenantScope;\nuse Core\Auth\Tenancy;\n$expresion;"))->toBe([4]);
})->with([
    'Venta::withoutGlobalScope(TenantScope::class)',
    'Venta::query()->withoutGlobalScope(TenantScope::class)',
    '$consulta?->withoutGlobalScope(TenantScope::class)',
    '$consulta->WITHOUTGLOBALSCOPE(Tenancy\TenantScope::class)',
    '$consulta->withoutGlobalScope("Core\\\\Auth\\\\Tenancy\\\\TenantScope")',
    '$consulta->withoutGlobalScope(new TenantScope)',
    '$consulta->withoutGlobalScope($filtro)',
    'Venta::withoutGlobalScopes()',
    '$consulta->withoutGlobalScopes([Otro::class])',
    '$consulta->withoutGlobalScopesExcept([])',
    '$venta->newQueryWithoutScopes()',
    '$venta->newQueryWithoutScope(TenantScope::class)',
    '$venta->newModelQuery()',
    'DB::connection("dueno")',
]);

it('acepta', function (string $expresion) {
    expect(FiltroQuitado::enCodigo("<?php\n$expresion;"))->toBe([]);
})->with([
    'Venta::query()->where("estado", "abierta")',
    '$consulta->withoutGlobalScope(Archivado::class)',
    '$consulta->withoutGlobalScope("archivado")',
    'DB::connection("pgsql")',
]);
