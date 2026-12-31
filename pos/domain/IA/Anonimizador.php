<?php

namespace Pos\Domain\IA;

final class Anonimizador
{
    private const string REFERENCIA = '/\[(?:CLIENTE|TRABAJADOR|TEL|DIR|CORREO|DOC|TEXTO)_\d+\]/iu';

    private const string INVISIBLES = '/[\x{00AD}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{FEFF}]/u';

    /** @var array<string, string> */
    private array $originales = [];

    /** @var array<string, string> */
    private array $referencias = [];

    /** @var array<string, int> */
    private array $cuentas = [];

    /** @var list<DatoPersonal> */
    private readonly array $conocidos;

    public function __construct(#[\SensitiveParameter] DatoPersonal ...$conocidos)
    {
        $this->conocidos = array_values($conocidos);
    }

    public function ocultar(#[\SensitiveParameter] string $texto): string
    {
        $limpio = preg_replace(self::INVISIBLES, '', $texto) ?? throw AnonimizacionImposible::textoIlegible();
        $oculto = $this->cambiar(self::REFERENCIA, $limpio, TipoDeDato::Texto);

        foreach ($this->conocidos as $dato) {
            if (! $dato->tipo->esPersona()) {
                $oculto = $this->cambiarTodos(Patrones::declarado($dato), $oculto, $dato->tipo);
            }
        }
        foreach (Patrones::datos() as [$tipo, $patron]) {
            $oculto = $this->cambiarFuera($patron, $oculto, $tipo);
        }
        foreach ($this->conocidos as $dato) {
            if ($dato->tipo->esPersona()) {
                $oculto = $this->cambiarTodos(Patrones::declarado($dato), $oculto, $dato->tipo);
            }
        }

        return $this->cambiarTodos(Patrones::nombres(), $oculto, TipoDeDato::Cliente);
    }

    public function restituir(mixed $respuesta): mixed
    {
        if (is_array($respuesta)) {
            return array_map($this->restituir(...), $respuesta);
        }
        if (! is_string($respuesta)) {
            return $respuesta;
        }

        return preg_replace_callback(
            self::REFERENCIA,
            fn (array $hallada): string => $this->originales[mb_strtoupper($hallada[0])] ?? throw AnonimizacionImposible::referenciaDesconocida(),
            $respuesta,
        ) ?? throw AnonimizacionImposible::textoIlegible();
    }

    /** @param  list<string>  $patrones */
    private function cambiarTodos(array $patrones, string $texto, TipoDeDato $tipo): string
    {
        foreach ($patrones as $patron) {
            $texto = $this->cambiarFuera($patron, $texto, $tipo);
        }

        return $texto;
    }

    private function cambiarFuera(string $patron, string $texto, TipoDeDato $tipo): string
    {
        $partes = preg_split('/(\[[A-Z]+_\d+\])/', $texto, flags: PREG_SPLIT_DELIM_CAPTURE);
        if ($partes === false) {
            throw AnonimizacionImposible::textoIlegible();
        }

        return implode('', array_map(
            fn (string $parte, int $posicion): string => $posicion % 2 === 1 ? $parte : $this->cambiar($patron, $parte, $tipo),
            $partes,
            array_keys($partes),
        ));
    }

    private function cambiar(string $patron, string $texto, TipoDeDato $tipo): string
    {
        return preg_replace_callback($patron, fn (array $hallado): string => $this->referencia($tipo, $hallado[0]), $texto)
            ?? throw AnonimizacionImposible::textoIlegible();
    }

    private function referencia(TipoDeDato $tipo, string $original): string
    {
        $comparable = $tipo->esNumero() ? (string) preg_replace('/[^\p{L}\p{N}]/u', '', $original) : $original;
        $clave = $tipo->value.':'.mb_strtolower($comparable);
        if (! isset($this->referencias[$clave])) {
            $numero = $this->cuentas[$tipo->value] = ($this->cuentas[$tipo->value] ?? 0) + 1;
            $this->referencias[$clave] = "[{$tipo->value}_$numero]";
            $this->originales[$this->referencias[$clave]] = $original;
        }

        return $this->referencias[$clave];
    }

    /** @return array<string, int> */
    public function __debugInfo(): array
    {
        return $this->cuentas;
    }

    /** @return never */
    public function __serialize(): array
    {
        throw AnonimizacionImposible::noSeGuarda();
    }
}
