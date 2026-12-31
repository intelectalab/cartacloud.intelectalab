<?php

use Pos\Application\IA\PreguntarALaIa;
use Pos\Application\IA\ProbarConexion;
use Pos\Domain\IA\Anonimizador;
use Pos\Domain\IA\PeticionAnonima;
use Pos\Infrastructure\IA\Proveedor;
use Symfony\Component\Finder\Finder;
use Tests\Arquitectura\UsosProhibidos;

const QUIEN_PUEDE_LLAMAR = ['IaServiceProvider.php', 'OpenAi.php', 'PreguntarALaIa.php', 'ProbarConexion.php'];

function llamadasDirectasALaIa(array $carpetas): array
{
    $usos = array_merge(...array_map(fn (string $carpeta) => UsosProhibidos::enCarpeta($carpeta, [Proveedor::class, 'Pos\Infrastructure\IA\OpenAi']), $carpetas));
    $direcciones = [];
    foreach (Finder::create()->files()->name('*.php')->in($carpetas)->sortByName() as $archivo) {
        if (preg_match('/api\.openai\.com|openai\.azure\.com/i', $archivo->getContents())) {
            $direcciones[] = $archivo->getFilename().':dirección';
        }
    }

    return array_values(array_filter([...$usos, ...$direcciones], fn (string $uso) => ! in_array(strstr($uso, ':', true), QUIEN_PUEDE_LLAMAR, true)));
}

it('nadie llama al proveedor fuera de la capa de IA', function () {
    $raiz = dirname(base_path(), 2);

    expect(llamadasDirectasALaIa(["$raiz/pos", "$raiz/core", app_path(), base_path('routes')]))->toBe([]);
});

it('rechaza los ejemplos que se la saltan', function () {
    expect(llamadasDirectasALaIa([base_path('tests/Violaciones/IA')]))
        ->toBe(['LlamaAlProveedor.php:5 usa Pos\Infrastructure\IA\Proveedor', 'LlamaAlProveedor.php:9 usa Pos\Infrastructure\IA\Proveedor', 'LlamaPorSuCuenta.php:dirección']);
});

it('el proveedor solo recibe peticiones anonimizadas', function () {
    $metodos = new ReflectionClass(Proveedor::class)->getMethods();
    $conDatos = array_values(array_filter($metodos, fn (ReflectionMethod $metodo) => $metodo->getNumberOfParameters() > 0));

    expect($conDatos)->toHaveCount(1)
        ->and((string) $conDatos[0]->getParameters()[0]->getType())->toBe(PeticionAnonima::class)
        ->and(array_filter($conDatos[0]->getParameters(), fn (ReflectionParameter $dato) => in_array((string) $dato->getType(), ['string', 'array', 'mixed', ''], true)))->toBe([]);
});

it('una petición anónima solo nace del anonimizador', function () {
    $clase = new ReflectionClass(PeticionAnonima::class);

    expect($clase->isFinal())->toBeTrue()
        ->and($clase->getConstructor()?->isPrivate())->toBeTrue()
        ->and((string) $clase->getMethod('desde')->getParameters()[1]->getType())->toBe(Anonimizador::class)
        ->and(new ReflectionClass(Anonimizador::class)->isFinal())->toBeTrue();
});

it('la prueba de conexión no acepta texto de quien la llama', function () {
    $tipos = array_map(fn (ReflectionParameter $dato) => (string) $dato->getType(), new ReflectionMethod(ProbarConexion::class, 'motivoDeFalla')->getParameters());

    expect($tipos)->not->toContain('string')->not->toContain('array')
        ->and(new ReflectionClass(PreguntarALaIa::class)->isFinal())->toBeTrue();
});
