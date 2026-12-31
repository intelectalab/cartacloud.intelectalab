<?php

namespace Core\Sunat\Documentos;

use DateTimeImmutable;

final readonly class DocumentoDeVenta implements Documento
{
    public const string FACTURA = '01';

    public const string BOLETA = '03';

    public const string NOTA_DE_CREDITO = '07';

    /** @param  list<Linea>  $lineas */
    public function __construct(
        private Emisor $emisor,
        public string $tipo,
        public string $serie,
        public int $correlativo,
        public DateTimeImmutable $emitidoEn,
        public ?Receptor $receptor,
        public array $lineas,
        public Totales $totales,
        public ?Modificacion $modificacion = null,
    ) {
        $this->revisarNumeracion();
        $this->revisarReceptor();
        $this->revisarTotales();
    }

    public function emisor(): Emisor
    {
        return $this->emisor;
    }

    public function numero(): string
    {
        return "$this->serie-$this->correlativo";
    }

    public function archivo(): string
    {
        return "{$this->emisor->ruc}-$this->tipo-{$this->numero()}";
    }

    public function esSobreFactura(): bool
    {
        return $this->tipo === self::FACTURA || $this->modificacion?->tipo === self::FACTURA;
    }

    public function tasaBp(): int
    {
        return max(0, ...array_map(fn (Linea $linea): int => $linea->tasaBp, $this->lineas));
    }

    private function revisarNumeracion(): void
    {
        $letra = $this->esSobreFactura() ? 'F' : 'B';
        $esNota = $this->tipo === self::NOTA_DE_CREDITO;
        if (! in_array($this->tipo, [self::FACTURA, self::BOLETA, self::NOTA_DE_CREDITO], true) || $esNota === ($this->modificacion === null)
            || preg_match("/\A{$letra}[A-Z0-9]{3}\z/", $this->serie) !== 1 || $this->correlativo < 1 || $this->correlativo > 99_999_999) {
            throw new DocumentoInvalido(MotivoDeDocumento::NumeracionInvalida);
        }
    }

    private function revisarReceptor(): void
    {
        if (! $this->esSobreFactura()) {
            return;
        }
        if ($this->receptor === null || trim($this->receptor->nombre) === '') {
            throw new DocumentoInvalido(MotivoDeDocumento::FaltaCliente);
        }
        if ($this->receptor->tipoDeDocumento !== '6' || ! Ruc::esValido($this->receptor->numero)) {
            throw new DocumentoInvalido(MotivoDeDocumento::RucInvalido);
        }
    }

    private function revisarTotales(): void
    {
        if ($this->lineas === []) {
            throw new DocumentoInvalido(MotivoDeDocumento::SinLineas);
        }
        $por = ['10' => 0, '20' => 0, '30' => 0];
        $igv = 0;
        $bolsas = 0;
        $tasas = [];
        foreach ($this->lineas as $linea) {
            $por[$linea->afectacion] += $linea->valorDeVentaCent;
            $igv += $linea->igvCent;
            $bolsas += $linea->bolsas;
            if ($linea->afectacion === '10') {
                $tasas[$linea->tasaBp] = true;
            }
        }
        if (count($tasas) > 1) {
            throw new DocumentoInvalido(MotivoDeDocumento::TasasMezcladas);
        }
        $totales = $this->totales;
        if ([$por['10'], $por['20'], $por['30'], $igv] !== [$totales->gravadoCent, $totales->exoneradoCent, $totales->inafectoCent, $totales->igvCent] || ! $totales->cuadran()) {
            throw new DocumentoInvalido(MotivoDeDocumento::TotalesDistintos);
        }
        if (($totales->icbperCent > 0) !== ($bolsas > 0) || ($bolsas > 0 && $totales->icbperCent % $bolsas !== 0)) {
            throw new DocumentoInvalido(MotivoDeDocumento::BolsasSinCantidad);
        }
    }
}
