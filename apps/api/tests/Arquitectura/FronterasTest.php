<?php

use Tests\Arquitectura\UsosProhibidos;

const DOMINIO = 'pos/domain';
const NUCLEO = 'core';

dataset('fronteras', [
    'el dominio no usa Laravel' => [DOMINIO, ['Illuminate', 'Laravel'], 'UsaLaravel'],
    'el dominio no usa ayudas globales de Laravel' => [DOMINIO, [
        'app', 'auth', 'cache', 'collect', 'config', 'dispatch', 'env', 'event',
        'logger', 'now', 'request', 'resolve', 'response', 'route', 'session',
    ], 'UsaAyudaGlobal'],
    'el dominio no usa la aplicación' => [DOMINIO, ['App'], 'UsaApp'],
    'el dominio no usa el núcleo' => [DOMINIO, ['Core'], 'UsaCore'],
    'el dominio no usa PDO' => [DOMINIO, ['PDO', 'mysqli', 'SQLite3'], 'UsaPdo'],
    'el dominio no usa la fachada DB' => [DOMINIO, ['DB'], 'UsaFachadaDeBase'],
    'el dominio no hace HTTP' => [DOMINIO, ['GuzzleHttp', 'curl_init', 'file_get_contents', 'fsockopen'], 'UsaHttp'],
    'el dominio no redondea por su cuenta' => [DOMINIO, ['floatval', 'round'], 'UsaRedondeo'],
    'el núcleo no conoce al POS' => [NUCLEO, ['Pos'], 'UsaPos'],
]);

it('se cumple en el código', function (string $carpeta, array $prohibidos) {
    expect(UsosProhibidos::enCarpeta(dirname(base_path(), 2)."/$carpeta", $prohibidos))->toBe([]);
})->with('fronteras');

it('rechaza el ejemplo que la incumple', function (string $carpeta, array $prohibidos, string $ejemplo) {
    $ejemplos = base_path('tests/Violaciones/'.($carpeta === NUCLEO ? 'Core' : 'Pos/Domain'));

    expect(implode("\n", UsosProhibidos::enCarpeta($ejemplos, $prohibidos)))->toContain("$ejemplo.php:");
})->with('fronteras');

it('rechaza cada nombre prohibido', function (string $carpeta, array $prohibidos) {
    foreach ($prohibidos as $prohibido) {
        expect(UsosProhibidos::enCodigo("<?php\nnamespace Ejemplo;\n\\$prohibido();", $prohibidos))
            ->toBe(["3 usa $prohibido"]);
    }
})->with('fronteras');

it('reconoce todas las formas de uso', function (string $linea) {
    expect(UsosProhibidos::enCodigo("<?php\nnamespace Pos\Domain;\n$linea", ['Core', 'config']))->not->toBe([]);
})->with([
    'importación' => 'use Core\Auth\Usuario;',
    'importación con alias' => 'use Core\Auth\Usuario as Persona;',
    'importación agrupada' => 'use Core\Auth\{Usuario, Sesion};',
    'nombre completo' => 'new \Core\Auth\Usuario;',
    'llamada estática' => '\Core\Auth\Usuario::buscar();',
    'tipo de parámetro' => 'function leer(\Core\Auth\Usuario $usuario) {}',
    'función sin importar' => 'config("app.name");',
    'mayúsculas distintas' => 'new \core\auth\Usuario;',
]);

it('no confunde nombres parecidos', function (string $linea) {
    expect(UsosProhibidos::enCodigo("<?php\nnamespace Pos\Domain;\n$linea", ['Core', 'round', 'event']))->toBe([]);
})->with([
    'otro espacio de nombres' => 'new \Corelacion\Dato;',
    'clase propia' => 'new Event;',
    'método propio' => '$redondeo->round(5);',
]);
