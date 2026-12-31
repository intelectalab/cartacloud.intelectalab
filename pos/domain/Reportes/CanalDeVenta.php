<?php

declare(strict_types=1);

namespace Pos\Domain\Reportes;

enum CanalDeVenta: string
{
    case Salon = 'salon';
    case Mostrador = 'mostrador';
    case ParaLlevar = 'para_llevar';
    case Delivery = 'delivery';
    case Marketplace = 'marketplace';
    case Kiosco = 'kiosco';
    case QrDeMesa = 'qr_mesa';
    case Whatsapp = 'whatsapp';
    case Web = 'web';
    case Evento = 'evento';

    public function nombre(): string
    {
        return match ($this) {
            self::Salon => 'Salón',
            self::Mostrador => 'Mostrador',
            self::ParaLlevar => 'Para llevar',
            self::Delivery => 'Delivery propio',
            self::Marketplace => 'Aplicaciones de delivery',
            self::Kiosco => 'Kiosco',
            self::QrDeMesa => 'Pedido desde la mesa',
            self::Whatsapp => 'WhatsApp',
            self::Web => 'Página web',
            self::Evento => 'Eventos',
        };
    }
}
