<?php

namespace Tests\Arquitectura;

use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use Symfony\Component\Finder\Finder;

final class ReglasDeValidacion
{
    private const string NO_REVISABLE = 'recibe reglas que no se pueden revisar';

    private const array SIN_MENSAJE = ['nullable', 'sometimes', 'bail', 'exclude', 'exclude_if', 'exclude_unless', 'exclude_with', 'exclude_without'];

    /**
     * @param  list<string>  $carpetas
     * @return list<string>
     */
    public static function enCarpetas(array $carpetas): array
    {
        $hallazgos = [];
        foreach (Finder::create()->files()->name('*.php')->in($carpetas)->sortByName() as $archivo) {
            foreach (self::incumplimientos($archivo->getContents()) as $hallazgo) {
                $hallazgos[] = $archivo->getFilename().':'.$hallazgo;
            }
        }

        return $hallazgos;
    }

    /** @return list<string> */
    public static function incumplimientos(string $codigo): array
    {
        $arbol = new ParserFactory()->createForHostVersion()->parse($codigo) ?? [];
        $arbol = new NodeTraverser(new NameResolver)->traverse($arbol);

        $hallazgos = [];
        foreach (new NodeFinder()->find($arbol, fn (Node $nodo) => self::conjuntosDeReglas($nodo) !== []) as $nodo) {
            foreach (self::conjuntosDeReglas($nodo) as $reglas) {
                $hallazgos = [...$hallazgos, ...self::revisar($reglas)];
            }
        }

        return $hallazgos;
    }

    /** @return list<Node> */
    private static function conjuntosDeReglas(Node $nodo): array
    {
        if ($nodo instanceof Node\Stmt\ClassMethod && in_array($nodo->name->toLowerString(), ['rules', 'reglas'], true)) {
            return array_values(array_filter(array_map(
                fn (Node\Stmt\Return_ $retorno) => $retorno->expr,
                new NodeFinder()->findInstanceOf($nodo->stmts ?? [], Node\Stmt\Return_::class),
            )));
        }

        $esLlamada = $nodo instanceof Expr\MethodCall || $nodo instanceof Expr\NullsafeMethodCall
            || $nodo instanceof Expr\StaticCall || $nodo instanceof Expr\FuncCall;
        $nombre = $esLlamada && ($nodo->name instanceof Node\Identifier || $nodo->name instanceof Node\Name)
            ? $nodo->name->toLowerString() : null;
        $posicion = match (true) {
            $nombre === 'validate' && ! $nodo instanceof Expr\FuncCall => 0,
            $nombre === 'validatewithbag' => 1,
            $nombre === 'validator' && $nodo instanceof Expr\FuncCall => 1,
            $nombre === 'make' && $nodo instanceof Expr\StaticCall && $nodo->class instanceof Node\Name
                && $nodo->class->getLast() === 'Validator' => 1,
            default => null,
        };
        $argumento = $posicion === null ? null : ($nodo->args[$posicion] ?? null);

        return $argumento instanceof Node\Arg ? [$argumento->value] : [];
    }

    /** @return list<string> */
    private static function revisar(Node $conjunto): array
    {
        if (! $conjunto instanceof Expr\Array_) {
            return [$conjunto->getStartLine().' '.self::NO_REVISABLE];
        }

        $hallazgos = [];
        foreach ($conjunto->items as $campo) {
            $reglas = $campo->value instanceof Expr\Array_ ? array_column($campo->value->items, 'value') : [$campo->value];
            foreach ($reglas as $regla) {
                foreach (self::nombres($regla) as $nombre) {
                    $motivo = self::motivo($nombre);
                    if ($motivo !== null) {
                        $hallazgos[] = $regla->getStartLine().' '.$motivo;
                    }
                }
            }
        }

        return $hallazgos;
    }

    /** @return list<string|null> */
    private static function nombres(Node $regla): array
    {
        while ($regla instanceof Expr\BinaryOp\Concat) {
            $regla = $regla->left;
        }
        if ($regla instanceof Node\Scalar\InterpolatedString && $regla->parts[0] instanceof Node\InterpolatedStringPart) {
            return explode('|', $regla->parts[0]->value);
        }
        if ($regla instanceof Expr\StaticCall && $regla->class instanceof Node\Name && $regla->name instanceof Node\Identifier
            && $regla->class->toString() === Rule::class) {
            return [Str::snake($regla->name->toString())];
        }

        return match (true) {
            $regla instanceof Node\Scalar\String_ => explode('|', $regla->value),
            $regla instanceof Expr\New_ => [],
            default => [null],
        };
    }

    private static function motivo(?string $regla): ?string
    {
        if ($regla === null) {
            return self::NO_REVISABLE;
        }

        $nombre = Str::before($regla, ':');

        return match (true) {
            in_array($nombre, ['integer', 'int'], true) && $regla !== 'integer:strict' => 'usa integer sin :strict',
            in_array($nombre, self::SIN_MENSAJE, true), Lang::hasForLocale("validation.$nombre", 'es') => null,
            default => "usa $nombre, que no tiene mensaje en español",
        };
    }
}
