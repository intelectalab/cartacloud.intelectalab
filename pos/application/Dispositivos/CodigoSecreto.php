<?php

namespace Pos\Application\Dispositivos;

use Core\Auth\Acceso\Token;
use Core\Auth\Tenancy\Tenancy;
use SensitiveParameter;

final readonly class CodigoSecreto
{
    private const string LETRAS = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    private const int LARGO = 8;

    private function __construct(public int $empresaId, private string $secreto) {}

    public static function nuevo(): self
    {
        $secreto = '';
        for ($posicion = 0; $posicion < self::LARGO; $posicion++) {
            $secreto .= self::LETRAS[random_int(0, strlen(self::LETRAS) - 1)];
        }

        return new self(Tenancy::actual(), $secreto);
    }

    public static function leer(#[SensitiveParameter] string $texto): ?self
    {
        $limpio = strtoupper((string) preg_replace('/\s+/', '', $texto));

        return preg_match('/\A([1-9]\d{0,17})-([A-Z2-9]{4})-?([A-Z2-9]{4})\z/', $limpio, $partes) === 1
            ? new self((int) $partes[1], $partes[2].$partes[3]) : null;
    }

    public function texto(): string
    {
        return $this->empresaId.'-'.implode('-', str_split($this->secreto, 4));
    }

    public function resumen(): string
    {
        return Token::resumen("$this->empresaId:$this->secreto");
    }
}
