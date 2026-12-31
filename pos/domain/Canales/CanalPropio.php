<?php

declare(strict_types=1);

namespace Pos\Domain\Canales;

use Pos\Domain\Reportes\CanalDeVenta;

enum CanalPropio: string
{
    case QrDeMesa = 'qr_mesa';
    case ParaLlevar = 'para_llevar';
    case Delivery = 'delivery';
    case Kiosco = 'kiosco';

    public function letra(): string
    {
        return match ($this) {
            self::QrDeMesa => 'M',
            self::ParaLlevar => 'L',
            self::Delivery => 'D',
            self::Kiosco => 'K',
        };
    }

    public function ajuste(): string
    {
        return match ($this) {
            self::QrDeMesa => 'pide_en_mesa',
            self::ParaLlevar => 'pide_para_llevar',
            self::Delivery => 'pide_delivery',
            self::Kiosco => 'pide_autopedido',
        };
    }

    public function seConsumeAqui(): bool
    {
        return $this === self::QrDeMesa || $this === self::Kiosco;
    }

    public function formaDePago(): string
    {
        return $this === self::Delivery ? 'al_recibir' : 'en_caja';
    }

    /** @return list<string> */
    public function preciosQueUsa(): array
    {
        return $this->seConsumeAqui() ? [$this->value, CanalDeVenta::Salon->value] : [$this->value];
    }

    public function estadoInicial(bool $confirmaMozo): EstadoDePedido
    {
        return $this === self::QrDeMesa && ! $confirmaMozo ? EstadoDePedido::Recibido : EstadoDePedido::PorConfirmar;
    }
}
