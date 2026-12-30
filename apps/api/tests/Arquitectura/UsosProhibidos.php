<?php

namespace Tests\Arquitectura;

use PhpParser\Node\Name;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use Symfony\Component\Finder\Finder;

final class UsosProhibidos
{
    /**
     * @param  list<string>  $prohibidos
     * @return list<string>
     */
    public static function enCarpeta(string $carpeta, array $prohibidos): array
    {
        $usos = [];
        foreach (Finder::create()->files()->name('*.php')->in($carpeta)->sortByName() as $archivo) {
            foreach (self::enCodigo($archivo->getContents(), $prohibidos) as $uso) {
                $usos[] = $archivo->getFilename().':'.$uso;
            }
        }

        return $usos;
    }

    /**
     * @param  list<string>  $prohibidos
     * @return list<string>
     */
    public static function enCodigo(string $codigo, array $prohibidos): array
    {
        $arbol = new ParserFactory()->createForHostVersion()->parse($codigo) ?? [];
        $arbol = new NodeTraverser(new NameResolver)->traverse($arbol);

        $usos = [];
        foreach (new NodeFinder()->findInstanceOf($arbol, Name::class) as $nombre) {
            if (self::estaProhibido($nombre->toString(), $prohibidos)) {
                $usos[] = $nombre->getStartLine().' usa '.$nombre->toString();
            }
        }

        return array_values(array_unique($usos));
    }

    /** @param  list<string>  $prohibidos */
    private static function estaProhibido(string $nombre, array $prohibidos): bool
    {
        return array_any(
            $prohibidos,
            fn (string $prohibido) => str_starts_with(strtolower($nombre).'\\', strtolower($prohibido).'\\'),
        );
    }
}
