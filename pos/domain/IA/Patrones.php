<?php

namespace Pos\Domain\IA;

final class Patrones
{
    private const string INICIO = '(?<!\d)(?<!\d[.,-])';

    private const string PARTICULAS = '(?:(?:de|del|la|las|los)\h+){0,2}';

    private const string PALABRA = "\\p{L}[\\p{L}\\p{M}'’-]*";

    private const string NO_ES_NOMBRE = '(?!(?:para|y|e|o|con|en|a|al|el|por|quiero|quisiera|pero|que|soy|mi|tengo|mesa|hoy|mañana|es|son|somos|está|a\h+las|gracias)(?!\p{L}))';

    /** @var array<string, string> */
    private const array LETRAS = ['a' => '[aáàâäã]', 'e' => '[eéèêë]', 'i' => '[iíìîï]', 'o' => '[oóòôöõ]', 'u' => '[uúùûü]', 'n' => '[nñ]', 'c' => '[cç]'];

    private const array SIN_TILDE = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ñ' => 'n', 'ç' => 'c',
    ];

    /** @return list<array{TipoDeDato, string}> */
    public static function datos(): array
    {
        $numero = '[\s.:°º#-]*(?:(?:n(?:ro|[°º])|n[úu]mero)\.?\s*)?(?:es\s+)?';
        $via = '(?:avenida|av|jir[oó]n|jr|calle|pasaje|psje|pje|prolongaci[oó]n|prol|carretera|alameda|malec[oó]n|urbanizaci[oó]n|urb|asentamiento\h+humano|aa\.?\h?hh)(?!\p{L})\.?\h*|(?<!\p{L})ca\.\h*';
        $detalle = '(?:,?\h*(?:departamento|dpto|dep|interior|int|piso|oficina|of|manzana|mz|lote|lt|block|torre)(?!\p{L})\.?\h*[\p{L}\d-]{1,6}(?!\p{L}))*';
        $manzana = '(?:manzana|mz)(?!\p{L})\.?\h*[\p{L}\d]{1,3}\h*,?\h*(?:lote|lt)(?!\p{L})\.?\h*\d{1,4}';

        return [
            [TipoDeDato::Correo, '/[\p{L}\p{N}._%+-]+\h*(?:@|[(\[]?\h*arroba\h*[)\]]?)\h*[\p{L}\p{N}-]+(?:\.[\p{L}\p{N}-]+)+/iu'],
            [TipoDeDato::Documento, '/'.self::INICIO.'(?:\d[\s-]?){12,18}\d(?!\d)/u'],
            [TipoDeDato::Documento, "/(?<!\\p{L})(?:dni|d\\.n\\.i\\.?|documento|ruc)(?!\\p{L})$numero\\K\\d(?:[\\s.-]?\\d){6,10}(?!\\d)/iu"],
            [TipoDeDato::Documento, "/(?<!\\p{L})(?:c\\.?e\\.?|carn[ée]t?(?:\\h+de\\h+extranjer[íi]a)?|pasaporte|ptp|cpp)(?!\\p{L})$numero\\K(?=[a-z\\d-]*\\d)[a-z\\d-]{6,12}(?![\\p{L}\\d])/iu"],
            [TipoDeDato::Documento, '/'.self::INICIO.'(?:10|15|16|17|20)\d{9}(?!\d)/u'],
            [TipoDeDato::Telefono, '/\+\d{1,3}(?:[\s().-]{0,2}\d){6,14}(?!\d)/u'],
            [TipoDeDato::Telefono, '/'.self::INICIO.'(?:51[\h.-]?)?9(?:[\h.-]?\d){8}(?!\d)/u'],
            [TipoDeDato::Telefono, '/\(0?\d{1,2}\)\s?\d{3}[\s-]?\d{3,4}(?!\d)/u'],
            [TipoDeDato::Telefono, '/'.self::INICIO.'0\d{1,2}[\s-]\d{3}[\s-]?\d{3,4}(?!\d)/u'],
            [TipoDeDato::Telefono, "/(?<!\\p{L})(?:tel[ée]fonos?|telf|tel|fono|fijo|celular(?:es)?|cel|whats\\h?app|wsp|m[óo]vil)(?!\\p{L})$numero\\K\\d(?:[\\s-]?\\d){5,11}(?!\\d)/iu"],
            [TipoDeDato::Documento, '/'.self::INICIO.'\d{8}(?!\d|[.,]\d)/u'],
            [TipoDeDato::Direccion, "/(?<!\\p{L})$manzana/iu"],
            [TipoDeDato::Direccion, "/(?<!\\p{L})(?:$via)[^\\n,;\\[\\]]{2,40}?(?<!\\d)\\d{1,5}(?!\\d)$detalle/iu"],
            [TipoDeDato::Direccion, "/(?<!\\p{L})(?i:$via)".self::PARTICULAS.'\p{Lu}[\p{L}\p{M}]*(?:\h+'.self::PARTICULAS."\\p{Lu}[\\p{L}\\p{M}]*){0,4}(?i:$detalle)/u"],
        ];
    }

    /** @return list<string> */
    public static function nombres(): array
    {
        $palabra = self::PALABRA;
        $nombres = self::alguna(NombresFrecuentes::NOMBRES);
        $apellidos = self::alguna(NombresFrecuentes::APELLIDOS);
        $mayusculas = '(?:\h+'.self::PARTICULAS."(?=\\p{Lu})$palabra)";
        $sueltas = '(?:\h+'.self::PARTICULAS.self::NO_ES_NOMBRE."$palabra){0,3}";
        $tratamiento = '(?:sr|sra|srta|señor|señora|señorita|don|doña|dr|dra|ing|lic)(?!\p{L})\.?\h+';

        return [
            '/(?<!\p{L})(?:me\h+llamo|mi\h+nombre\h+es|a\h+nombre\h+de|de\h+parte\h+de|atentamente,?|atte\.?,?|(?:cliente|nombres?|titular|contacto|recibe|solicitante)\h*:)\h*(?<=[\h:,.])(?:(?:el|la)\h+)?(?:'.$tratamiento.')?\K'.self::NO_ES_NOMBRE."$palabra$sueltas/iu",
            "/(?<!\\p{L})(?i:$tratamiento)\\K(?=\\p{Lu})$palabra$mayusculas{0,3}/u",
            "/(?<!\\p{L})$tratamiento\\K(?:$nombres|$apellidos)(?!\\p{L})/iu",
            "/(?<!\\p{L})(?=\\p{Lu})(?i:$nombres)(?!\\p{L})$mayusculas{0,4}/u",
            "/(?<!\\p{L})(?:$nombres|$apellidos)\\h+".self::PARTICULAS."$apellidos(?!\\p{L})/iu",
        ];
    }

    /** @return list<string> */
    public static function declarado(#[\SensitiveParameter] DatoPersonal $dato): array
    {
        $palabras = preg_split('/\s+/u', trim($dato->valor), flags: PREG_SPLIT_NO_EMPTY);
        if ($palabras === false) {
            throw AnonimizacionImposible::textoIlegible();
        }
        if ($palabras === []) {
            return [];
        }
        $propias = array_filter($palabras, fn (string $palabra): bool => mb_strlen($palabra) > 1
            && ! in_array(mb_strtolower($palabra), ['de', 'del', 'la', 'las', 'los', 'y'], true));
        if (! $dato->tipo->esPersona() || $propias === []) {
            return ['/(?<![\p{L}\d])'.implode('\s+', array_map(self::flexible(...), $palabras)).'(?![\p{L}\d])/iu'];
        }

        $alguna = self::alguna(array_values($propias));
        $siguiente = '(?:\h+'.self::PARTICULAS."$alguna(?![\\p{L}\\p{M}]))";

        return $dato->declarada
            ? ["/(?<!\\p{L})$alguna(?![\\p{L}\\p{M}])$siguiente*/iu"]
            : ["/(?<!\\p{L})$alguna(?![\\p{L}\\p{M}])$siguiente+/iu", "/(?<!\\p{L})(?=\\p{Lu})(?i:$alguna)(?![\\p{L}\\p{M}])/u"];
    }

    /** @param  list<string>  $palabras */
    private static function alguna(array $palabras): string
    {
        usort($palabras, fn (string $una, string $otra): int => mb_strlen($otra) <=> mb_strlen($una));

        return '(?:'.implode('|', array_map(self::flexible(...), $palabras)).')';
    }

    private static function flexible(string $palabra): string
    {
        $letras = mb_str_split(strtr(mb_strtolower($palabra), self::SIN_TILDE));

        return implode('', array_map(fn (string $letra): string => (self::LETRAS[$letra] ?? preg_quote($letra, '/')).'\p{M}*', $letras));
    }
}
