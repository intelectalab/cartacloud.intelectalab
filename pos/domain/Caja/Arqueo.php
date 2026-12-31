<?php

declare(strict_types=1);

namespace Pos\Domain\Caja;

use Pos\Domain\Calculo\EnteroExacto;

final readonly class Arqueo
{
    /** @param  list<DiferenciaPorForma>  $porForma */
    private function __construct(
        public array $porForma,
        public int $esperadoCent,
        public int $declaradoCent,
        public int $diferenciaCent,
    ) {}

    /**
     * @param  array<string, int>  $esperado
     * @param  array<string, int>  $declarado
     */
    public static function comparar(array $esperado, array $declarado): self
    {
        $formasPorDeclarar = FormaDePago::delArqueo();
        $formas = array_column($formasPorDeclarar, 'value');
        if (array_diff($formas, array_keys($declarado)) !== []) {
            throw new CajaInvalida(MotivoDeCaja::FormaSinDeclarar);
        }
        if (array_diff(array_keys($declarado), $formas) !== []) {
            throw new CajaInvalida(MotivoDeCaja::FormaNoSeDeclara);
        }
        CajaInvalida::siEsNegativo(...array_values($declarado));

        $porForma = array_map(fn (FormaDePago $forma) => new DiferenciaPorForma(
            $forma,
            $esperado[$forma->value] ?? 0,
            $declarado[$forma->value],
        ), $formasPorDeclarar);
        $totalEsperado = EnteroExacto::sumar(...array_column($porForma, 'esperadoCent'));
        $totalDeclarado = EnteroExacto::sumar(...array_column($porForma, 'declaradoCent'));

        return new self($porForma, $totalEsperado, $totalDeclarado, $totalDeclarado - $totalEsperado);
    }

    public function faltanteCent(): int
    {
        return EnteroExacto::sumar(...array_map(
            fn (DiferenciaPorForma $linea) => max(0, -$linea->diferenciaCent),
            $this->porForma,
        ));
    }
}
