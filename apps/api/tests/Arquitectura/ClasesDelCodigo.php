<?php

namespace Tests\Arquitectura;

use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use ReflectionClass;
use Symfony\Component\Finder\Finder;

final class ClasesDelCodigo
{
    /** @return list<string> */
    public static function carpetasReales(): array
    {
        $raiz = dirname(base_path(), 2);

        return ["$raiz/core", "$raiz/pos", app_path()];
    }

    /**
     * @param  list<string>  $carpetas
     * @param  class-string  $tipo
     * @return list<ReflectionClass<object>>
     */
    public static function concretas(array $carpetas, string $tipo): array
    {
        $clases = [];
        foreach (Finder::create()->files()->name('*.php')->in($carpetas)->sortByName() as $archivo) {
            $arbol = new ParserFactory()->createForHostVersion()->parse($archivo->getContents()) ?? [];
            $arbol = new NodeTraverser(new NameResolver)->traverse($arbol);
            foreach (new NodeFinder()->findInstanceOf($arbol, Class_::class) as $nodo) {
                if ($nodo->namespacedName === null) {
                    continue;
                }
                $clase = new ReflectionClass($nodo->namespacedName->toString());
                if ($clase->isSubclassOf($tipo) && ! $clase->isAbstract()) {
                    $clases[] = $clase;
                }
            }
        }

        return $clases;
    }
}
