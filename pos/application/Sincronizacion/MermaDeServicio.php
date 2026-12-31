<?php

namespace Pos\Application\Sincronizacion;

use Pos\Application\Comercial\ConsultarConsumos;
use Pos\Domain\Costeo\CosteoDeMerma;
use Pos\Domain\Costeo\TipoDeMovimientoDeStock;
use Pos\Infrastructure\Costeo\MermaRegistrada;
use Pos\Infrastructure\Costeo\Origen;
use Pos\Infrastructure\Sincronizacion\DescargaDeInsumos;
use Pos\Infrastructure\Sincronizacion\LineaRecibida;
use Pos\Infrastructure\Sincronizacion\VentaRecibida;

final readonly class MermaDeServicio
{
    public function __construct(private DescargaDeInsumos $insumos, private ConsultarConsumos $consumos) {}

    /** @param  array<string, mixed>  $datos */
    public function guardar(OperacionDelEquipo $operacion, VentaRecibida $venta, LineaRecibida $linea, array $datos, string $mermaId): void
    {
        $consumos = $this->consumos->deLineaGuardada($venta->local_id, $linea->id, $datos['ocurrido_en']);
        MermaRegistrada::query()->create([
            'id' => $mermaId, 'local_id' => $venta->local_id, 'clase' => 'servicio', 'producto_id' => $linea->producto_id,
            'cantidad_mil' => $datos['cantidad_mil'],
            'costo_cent' => CosteoDeMerma::deServicio($datos['cantidad_mil'], $consumos->costoUnitMc($linea->id), $datos['anulacion_id']),
            'causa' => $datos['causa'], 'causa_texto' => $datos['causa_texto'] ?? null, 'item_anulacion_id' => $datos['anulacion_id'],
            'registrado_por' => $operacion->personaId(), 'ocurrido_en' => $datos['ocurrido_en'],
        ]);
        $this->insumos->descontar(
            $venta->local_id, $consumos->insumos([$linea->id => $datos['cantidad_mil']]),
            TipoDeMovimientoDeStock::Merma, new Origen('merma', $mermaId), $venta->dia_operativo,
        );
    }
}
