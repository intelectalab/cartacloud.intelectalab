<?php

use Core\Auth\Tenancy\TrabajoDeTenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Tests\Arquitectura\ClasesDelCodigo;

function llevaModelos(?ReflectionType $tipo): bool
{
    return match (true) {
        $tipo instanceof ReflectionNamedType => is_a($tipo->getName(), Model::class, true)
            || is_a($tipo->getName(), Collection::class, true),
        $tipo instanceof ReflectionUnionType, $tipo instanceof ReflectionIntersectionType => array_any($tipo->getTypes(), llevaModelos(...)),
        default => false,
    };
}

function trabajosIncorrectos(array $carpetas): array
{
    $archivoDelTrait = new ReflectionClass(TrabajoDeTenant::class)->getFileName();
    $motivos = [];
    foreach (ClasesDelCodigo::concretas($carpetas, ShouldQueue::class) as $clase) {
        $datos = [...$clase->getConstructor()?->getParameters() ?? [], ...$clase->getProperties()];
        $motivo = match (true) {
            ! in_array(TrabajoDeTenant::class, class_uses_recursive($clase->getName()), true) => 'no usa TrabajoDeTenant',
            $clase->getMethod('middleware')->getFileName() !== $archivoDelTrait => 'reemplaza middleware()',
            array_any($datos, fn (ReflectionParameter|ReflectionProperty $dato) => llevaModelos($dato->getType())) => 'recibe un modelo',
            default => null,
        };
        if ($motivo !== null) {
            $motivos[$clase->getShortName()] = $motivo;
        }
    }

    return $motivos;
}

it('todo trabajo en cola lleva su empresa y no recibe modelos', function () {
    expect(trabajosIncorrectos(ClasesDelCodigo::carpetasReales()))->toBe([]);
});

it('rechaza cada ejemplo que lo incumple y acepta el correcto', function () {
    expect(trabajosIncorrectos([base_path('tests/Violaciones/Trabajos'), base_path('tests/Aislamiento/Trabajos')]))->toBe([
        'TrabajoConModelo' => 'recibe un modelo',
        'TrabajoConOtroMiddleware' => 'reemplaza middleware()',
        'TrabajoSinTenant' => 'no usa TrabajoDeTenant',
    ]);
});
