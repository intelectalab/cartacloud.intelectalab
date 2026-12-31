<?php

declare(strict_types=1);

namespace Pos\Domain\Permisos;

enum RolDeFabrica: string
{
    case Cajero = 'Cajero';
    case Mozo = 'Mozo';
    case Cocina = 'Cocina';
    case Supervisor = 'Supervisor';
    case Administrador = 'Administrador';
    case Dueno = 'Dueño';

    private const array ATENCION = [
        Capacidad::MesaAbrir, Capacidad::PedidoTomar, Capacidad::ComandaEnviar, Capacidad::CuentaDividir,
        Capacidad::CuentaUnir, Capacidad::CuentaTransferir, Capacidad::PrecuentaImprimir,
    ];

    private const array CAJA = [
        Capacidad::VentaCobrar, Capacidad::TurnoAbrir, Capacidad::TurnoCerrar, Capacidad::CajaMovimiento,
    ];

    private const array SUPERVISION = [
        Capacidad::ItemAnularEnviado, Capacidad::DescuentoSobreTope, Capacidad::CajonAbrirSinVenta,
        Capacidad::PrecioModificarEnVenta, Capacidad::TurnoCerrarConFaltante, Capacidad::CortesiaAplicar,
        Capacidad::AgotadoMarcar, Capacidad::RecetaVer, Capacidad::InventarioMover, Capacidad::InventarioContar,
        Capacidad::ReporteOperativo,
    ];

    private const array SOLO_DEL_DUENO = [
        Capacidad::RolGestionar, Capacidad::DatosExportar, Capacidad::FranquiciaGestionar,
    ];

    /** @return list<Capacidad> */
    public function capacidades(): array
    {
        return match ($this) {
            self::Cajero => [...self::ATENCION, ...self::CAJA, Capacidad::AgotadoMarcar],
            self::Mozo => self::ATENCION,
            self::Cocina => [Capacidad::AgotadoMarcar, Capacidad::RecetaVer],
            self::Supervisor => [...self::ATENCION, ...self::CAJA, ...self::SUPERVISION],
            self::Administrador => array_values(array_filter(
                Capacidad::cases(),
                fn (Capacidad $capacidad): bool => ! in_array($capacidad, self::SOLO_DEL_DUENO, true),
            )),
            self::Dueno => Capacidad::cases(),
        };
    }

    public function topes(): Topes
    {
        return $this === self::Cajero ? new Topes(faltanteCent: 500) : new Topes;
    }
}
