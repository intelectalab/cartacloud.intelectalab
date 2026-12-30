<?php

use Symfony\Component\Finder\Finder;

function comentariosNoPermitidos(string $codigo): array
{
    $anotacionDeTipo = '/@(param|return|var|template|extends|implements|mixin|property)\b/';

    return array_values(array_map(
        fn (PhpToken $token) => $token->line,
        array_filter(
            PhpToken::tokenize($codigo),
            fn (PhpToken $token) => $token->is([T_COMMENT, T_DOC_COMMENT])
                && ! ($token->is(T_DOC_COMMENT) && preg_match($anotacionDeTipo, $token->text)),
        ),
    ));
}

it('detecta comentarios y acepta anotaciones de tipos', function () {
    expect(comentariosNoPermitidos("<?php\n// nota\n\$a = 1;\n/** explica */\n# otra\n"))->toBe([2, 4, 5])
        ->and(comentariosNoPermitidos("<?php\n/** @var int \$a */\n\$a = 1;\n"))->toBe([]);
});

it('no hay comentarios en el código PHP', function () {
    $raiz = dirname(base_path(), 2);
    $archivos = Finder::create()->files()->name(['*.php', 'artisan'])
        ->in(["$raiz/apps/api", "$raiz/core", "$raiz/pos"])
        ->exclude(['vendor', 'storage', 'bootstrap/cache']);

    $hallazgos = [];
    foreach ($archivos as $archivo) {
        foreach (comentariosNoPermitidos($archivo->getContents()) as $linea) {
            $hallazgos[] = $archivo->getRelativePathname().':'.$linea;
        }
    }

    expect($hallazgos)->toBe([]);
});
