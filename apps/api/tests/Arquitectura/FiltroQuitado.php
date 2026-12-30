<?php

namespace Tests\Arquitectura;

use Core\Auth\Tenancy\TenantScope;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use Symfony\Component\Finder\Finder;

final class FiltroQuitado
{
    private const array SIEMPRE_PROHIBIDOS = [
        'withoutglobalscopes', 'withoutglobalscopesexcept', 'newquerywithoutscopes', 'newquerywithoutscope',
        'newmodelquery', 'newqueryforrestoration',
    ];

    /**
     * @param  list<string>  $carpetas
     * @return list<string>
     */
    public static function enCarpetas(array $carpetas): array
    {
        $hallazgos = [];
        foreach (Finder::create()->files()->name('*.php')->in($carpetas)->sortByName() as $archivo) {
            foreach (self::enCodigo($archivo->getContents()) as $linea) {
                $hallazgos[] = $archivo->getFilename().':'.$linea;
            }
        }

        return $hallazgos;
    }

    /** @return list<int> */
    public static function enCodigo(string $codigo): array
    {
        $arbol = new ParserFactory()->createForHostVersion()->parse($codigo) ?? [];
        $arbol = new NodeTraverser(new NameResolver)->traverse($arbol);

        return array_map(
            fn (Node $nodo) => $nodo->getStartLine(),
            new NodeFinder()->find($arbol, self::estaProhibido(...)),
        );
    }

    private static function estaProhibido(Node $nodo): bool
    {
        if ($nodo instanceof String_) {
            return $nodo->value === 'dueno';
        }

        $esLlamada = $nodo instanceof MethodCall || $nodo instanceof NullsafeMethodCall || $nodo instanceof StaticCall;
        if (! $esLlamada || ! $nodo->name instanceof Identifier) {
            return false;
        }

        $metodo = $nodo->name->toLowerString();

        return in_array($metodo, self::SIEMPRE_PROHIBIDOS, true)
            || ($metodo === 'withoutglobalscope' && ! self::quitaOtroFiltro($nodo->args[0] ?? null));
    }

    private static function quitaOtroFiltro(?Node $argumento): bool
    {
        $valor = $argumento instanceof Arg ? $argumento->value : null;
        $filtro = match (true) {
            $valor instanceof String_ => $valor->value,
            $valor instanceof ClassConstFetch && $valor->class instanceof Name
                && $valor->name instanceof Identifier && $valor->name->toLowerString() === 'class' => $valor->class->toString(),
            default => null,
        };

        return $filtro !== null && strcasecmp(ltrim($filtro, '\\'), TenantScope::class) !== 0;
    }
}
