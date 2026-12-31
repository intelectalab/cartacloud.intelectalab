<?php

namespace Pos\Application\Costeo;

use Core\Audit\Bitacora;
use Pos\Domain\Permisos\Capacidad;

final readonly class RegistrarProduccion
{
    public function __construct(private Operacion $operacion, private AsentarProduccion $asentar) {}

    public function producir(int $localId, int $insumoId, int $tandasMil, int $producidoMil): string
    {
        return $this->operacion->enLocal(Capacidad::InventarioMover, $localId, function () use ($localId, $insumoId, $tandasMil, $producidoMil): string {
            $produccion = $this->asentar->enLocal($localId, $insumoId, $tandasMil, $producidoMil);
            Bitacora::registrar(AccionDeCosteo::RegistrarProduccion, 'produccion', $produccion->id, [
                'insumo_id' => $insumoId, 'version' => $produccion->versionId, 'tandas_mil' => $tandasMil, 'producido_mil' => $producidoMil,
            ], $localId);

            return $produccion->id;
        });
    }
}
