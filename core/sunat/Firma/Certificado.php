<?php

namespace Core\Sunat\Firma;

use Core\Sunat\Documentos\Ruc;
use DateTimeImmutable;
use LogicException;

final readonly class Certificado
{
    private const string CIFRADO_ANTIGUO = '0308010C';

    private function __construct(
        #[\SensitiveParameter] private string $clavePrivada,
        public string $certificado,
        public string $titular,
        public DateTimeImmutable $desde,
        public DateTimeImmutable $hasta,
        /** @var list<string> */
        public array $rucs,
    ) {}

    public static function abrir(#[\SensitiveParameter] string $archivo, #[\SensitiveParameter] string $contrasena): self
    {
        while (openssl_error_string() !== false) {
        }
        $partes = [];
        if (! openssl_pkcs12_read($archivo, $partes, $contrasena)) {
            throw new CertificadoInvalido(str_contains(self::errores(), self::CIFRADO_ANTIGUO) ? MotivoDeCertificado::FormatoAntiguo : MotivoDeCertificado::ArchivoOClave);
        }
        if (! isset($partes['pkey'], $partes['cert'])) {
            throw new CertificadoInvalido(MotivoDeCertificado::SinClavePrivada);
        }
        $datos = openssl_x509_parse($partes['cert']) ?: throw new CertificadoInvalido(MotivoDeCertificado::ArchivoOClave);
        $titular = $datos['subject'] ?? [];
        $textos = [];
        array_walk_recursive($titular, function (mixed $texto) use (&$textos): void {
            $textos[] = (string) $texto;
        });
        preg_match_all('/(?<!\d)\d{11}(?!\d)/', implode(' ', $textos), $numeros);

        return new self(
            $partes['pkey'],
            $partes['cert'],
            implode(' ', (array) ($titular['CN'] ?? $textos)),
            new DateTimeImmutable('@'.$datos['validFrom_time_t']),
            new DateTimeImmutable('@'.$datos['validTo_time_t']),
            array_values(array_filter(array_unique($numeros[0]), Ruc::esValido(...))),
        );
    }

    public function exigirUtil(string $ruc, DateTimeImmutable $ahora): void
    {
        $motivo = match (true) {
            $ahora < $this->desde => MotivoDeCertificado::TodaviaNoVigente,
            $ahora > $this->hasta => MotivoDeCertificado::Vencido,
            $this->rucs !== [] && ! in_array($ruc, $this->rucs, true) => MotivoDeCertificado::OtroRuc,
            ! $this->firmaBien() => MotivoDeCertificado::NoFirma,
            default => null,
        };
        if ($motivo !== null) {
            throw new CertificadoInvalido($motivo);
        }
    }

    public function firmar(string $texto): string
    {
        $firma = '';
        if (! openssl_sign($texto, $firma, $this->clavePrivada, OPENSSL_ALGO_SHA256)) {
            throw new CertificadoInvalido(MotivoDeCertificado::NoFirma);
        }

        return $firma;
    }

    public function enBase64(): string
    {
        return (string) preg_replace('/-----[^-]+-----|\s+/', '', $this->certificado);
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['titular' => $this->titular, 'clave' => 'oculta'];
    }

    /** @return never */
    public function __serialize(): array
    {
        throw new LogicException('El certificado no se guarda fuera de la base.');
    }

    private function firmaBien(): bool
    {
        try {
            return openssl_verify('prueba', $this->firmar('prueba'), $this->certificado, OPENSSL_ALGO_SHA256) === 1;
        } catch (CertificadoInvalido) {
            return false;
        }
    }

    private static function errores(): string
    {
        $todos = '';
        while (($error = openssl_error_string()) !== false) {
            $todos .= $error;
        }

        return $todos;
    }
}
