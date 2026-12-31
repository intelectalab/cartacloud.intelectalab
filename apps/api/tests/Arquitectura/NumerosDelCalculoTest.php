<?php

use PhpParser\Node;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\Cast;
use PhpParser\Node\Scalar;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Symfony\Component\Finder\Finder;

const NUMEROS_DEL_CALCULO = [0, 1, 2, 1000, 10000, 9007199254740991];
const POPULARIDAD_DE_INICIO = 7000;

function numerosNoPermitidos(string $codigo, array $permitidos = NUMEROS_DEL_CALCULO): array
{
    $arbol = new ParserFactory()->createForHostVersion()->parse($codigo) ?? [];
    $hallazgos = new NodeFinder()->find($arbol, fn (Node $nodo) => match (true) {
        $nodo instanceof Scalar\Int_ => ! in_array($nodo->value, $permitidos, true),
        $nodo instanceof Scalar\Float_,
        $nodo instanceof BinaryOp\Div,
        $nodo instanceof BinaryOp\Pow,
        $nodo instanceof AssignOp\Div,
        $nodo instanceof AssignOp\Pow,
        $nodo instanceof Cast\Double => true,
        default => false,
    });

    return array_map(fn (Node $nodo) => $nodo->getStartLine().' '.$nodo->getType(), $hallazgos);
}

it('el cálculo solo usa los números de la fórmula', function (string $carpeta, array $adicionales) {
    $archivos = Finder::create()->files()->name('*.php')->in(dirname(base_path(), 2)."/pos/domain/$carpeta");
    $hallazgos = [];
    foreach ($archivos as $archivo) {
        foreach (numerosNoPermitidos($archivo->getContents(), [...NUMEROS_DEL_CALCULO, ...$adicionales]) as $hallazgo) {
            $hallazgos[] = $archivo->getFilename().':'.$hallazgo;
        }
    }

    expect($archivos->count())->toBeGreaterThan(0)
        ->and($hallazgos)->toBe([]);
})->with([
    'impuestos' => ['Calculo', []],
    'costos' => ['Costeo', [POPULARIDAD_DE_INICIO]],
    'promociones' => ['Comercial', []],
]);

it('rechaza', function (string $expresion) {
    expect(numerosNoPermitidos("<?php\n\$r = $expresion;"))->toHaveCount(1);
})->with(['18', '1050', '7000', '0.18', '1.18', '1.0', '$a / $b', '$a /= $b', '$a ** $b', '$a **= $b', '(float) $a']);

it('acepta', function (string $expresion) {
    expect(numerosNoPermitidos("<?php\n\$r = $expresion;"))->toBe([]);
})->with(['10000', 'intdiv($a, $b)', '$a % $b', '-1']);
