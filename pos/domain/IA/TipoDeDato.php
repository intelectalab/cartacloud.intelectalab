<?php

namespace Pos\Domain\IA;

enum TipoDeDato: string
{
    case Cliente = 'CLIENTE';
    case Trabajador = 'TRABAJADOR';
    case Telefono = 'TEL';
    case Direccion = 'DIR';
    case Correo = 'CORREO';
    case Documento = 'DOC';
    case Texto = 'TEXTO';

    public function esPersona(): bool
    {
        return $this === self::Cliente || $this === self::Trabajador;
    }

    public function esNumero(): bool
    {
        return $this === self::Telefono || $this === self::Documento;
    }
}
