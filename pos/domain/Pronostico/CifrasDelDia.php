<?php

declare(strict_types=1);

namespace Pos\Domain\Pronostico;

use Pos\Domain\Reportes\Soles;

final readonly class CifrasDelDia
{
    /** @param  list<array{nombre: string, venta_neta_cent: int}>  $locales */
    public function __construct(
        public string $dia,
        public int $ventaNetaCent,
        public int $cuentas,
        public ?int $ticketCent,
        public ?int $ventaHabitualCent,
        public ?string $platoMasVendido,
        public int $anuladosDespuesDeEnviar,
        public array $locales,
    ) {}

    public function huboMovimiento(): bool
    {
        return $this->cuentas !== 0 || $this->ventaNetaCent !== 0;
    }

    /** @return array<string, mixed> */
    public function comoDatos(): array
    {
        return [
            'dia' => $this->dia, 'venta_neta_cent' => $this->ventaNetaCent, 'cuentas' => $this->cuentas, 'ticket_cent' => $this->ticketCent,
            'venta_habitual_cent' => $this->ventaHabitualCent, 'plato_mas_vendido' => $this->platoMasVendido,
            'anulados_despues_de_enviar' => $this->anuladosDespuesDeEnviar, 'locales' => $this->locales,
        ];
    }

    /** @return list<string> */
    public function frases(): array
    {
        if (! $this->huboMovimiento()) {
            return ['No hubo ventas registradas en el día.'];
        }
        $cuentas = $this->cuentas === 1 ? '1 cuenta' : number_format($this->cuentas).' cuentas';
        $frases = ['Vendiste '.Soles::escribir($this->ventaNetaCent)." sin IGV en $cuentas."];
        if ($this->ticketCent !== null) {
            $frases[] = 'Cada cuenta dejó en promedio '.Soles::escribir($this->ticketCent).'.';
        }
        if ($this->ventaHabitualCent !== null) {
            $diferencia = $this->ventaNetaCent - $this->ventaHabitualCent;
            $frases[] = match (true) {
                $diferencia > 0 => 'Son '.Soles::escribir($diferencia).' más de lo habitual para ese día de la semana.',
                $diferencia < 0 => 'Son '.Soles::escribir(-$diferencia).' menos de lo habitual para ese día de la semana.',
                default => 'Es lo habitual para ese día de la semana.',
            };
        }
        if ($this->platoMasVendido !== null) {
            $frases[] = "Lo que más vendió fue $this->platoMasVendido.";
        }
        if (count($this->locales) > 1) {
            $mejor = $this->locales[0];
            $frases[] = "El local que más vendió fue {$mejor['nombre']}, con ".Soles::escribir($mejor['venta_neta_cent']).'.';
        }
        if ($this->anuladosDespuesDeEnviar > 0) {
            $frases[] = $this->anuladosDespuesDeEnviar === 1
                ? 'Se anuló 1 pedido que ya estaba en cocina.'
                : "Se anularon $this->anuladosDespuesDeEnviar pedidos que ya estaban en cocina.";
        }

        return $frases;
    }

    public function plantilla(): string
    {
        return implode(' ', $this->frases());
    }
}
