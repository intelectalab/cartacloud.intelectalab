<?php

namespace Pos\Api\Comercial;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Illuminate\Http\Request;

final class Filtros
{
    /**
     * @param  non-empty-list<string>  $permitidos
     * @return list<string>
     */
    public static function opciones(Request $peticion, string $campo, array $permitidos): array
    {
        $elegidos = self::separar($peticion, $campo);

        return array_diff($elegidos, $permitidos) === [] ? $elegidos : throw self::invalido($campo);
    }

    /** @return list<int> */
    public static function ids(Request $peticion, string $campo): array
    {
        return array_map(
            fn (string $id): int => preg_match('/\A[1-9][0-9]{0,17}\z/', $id) === 1 ? (int) $id : throw self::invalido($campo),
            self::separar($peticion, $campo),
        );
    }

    public static function siONo(Request $peticion, string $campo): ?bool
    {
        $peticion->validate([$campo => ['nullable', 'in:true,false,0,1']]);

        return $peticion->filled($campo) ? $peticion->boolean($campo) : null;
    }

    /** @return list<string> */
    private static function separar(Request $peticion, string $campo): array
    {
        $valor = $peticion->query($campo) ?? '';

        return is_string($valor) ? array_values(array_filter(explode(',', $valor), fn (string $uno): bool => $uno !== '')) : throw self::invalido($campo);
    }

    private static function invalido(string $campo): Problema
    {
        return Problema::de(CodigoDeError::DatosInvalidos, [$campo => 'Elige una de las opciones disponibles.']);
    }
}
