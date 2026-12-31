<?php

namespace Pos\Infrastructure\IA;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Pos\Domain\IA\AnonimizacionImposible;
use Pos\Domain\IA\DatoPersonal;
use Pos\Domain\IA\TipoDeDato;

final class PersonasDeLaEmpresa
{
    private const string PRIMERA_PALABRA = "split_part(translate(lower(btrim(nombre)), 'áéíóúüñ', 'aeiouun'), ' ', 1)";

    private const array SIN_TILDE = ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n'];

    /** @return list<DatoPersonal> */
    public static function mencionadas(#[\SensitiveParameter] string $texto): array
    {
        $palabras = preg_split('/[^\p{L}\p{M}\'’-]+/u', strtr(mb_strtolower($texto), self::SIN_TILDE), flags: PREG_SPLIT_NO_EMPTY);
        if ($palabras === false) {
            throw AnonimizacionImposible::textoIlegible();
        }
        $trabajadores = self::nombres('usuario')->pluck('nombre');
        $clientes = self::nombres('cliente')
            ->whereRaw(self::PRIMERA_PALABRA.' in (select jsonb_array_elements_text(?::jsonb))', [json_encode(array_values(array_unique($palabras)), JSON_THROW_ON_ERROR)])
            ->pluck('nombre');

        return [...self::como(TipoDeDato::Trabajador, $trabajadores), ...self::como(TipoDeDato::Cliente, $clientes)];
    }

    /**
     * @param  Collection<int, mixed>  $nombres
     * @return list<DatoPersonal>
     */
    private static function como(TipoDeDato $tipo, Collection $nombres): array
    {
        return array_values($nombres->map(fn (mixed $nombre): DatoPersonal => new DatoPersonal($tipo, (string) $nombre, declarada: false))->all());
    }

    private static function nombres(string $tabla): Builder
    {
        return DB::table($tabla)->where('tenant_id', Tenancy::actual())->whereNotNull('nombre')->distinct();
    }
}
