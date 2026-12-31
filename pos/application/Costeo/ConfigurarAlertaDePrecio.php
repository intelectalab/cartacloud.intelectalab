<?php

namespace Pos\Application\Costeo;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Core\Auth\Tenancy\Tenancy;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Costeo\AlertaDeLaEmpresa;

final readonly class ConfigurarAlertaDePrecio
{
    private const int MAXIMO_BP = 10000;

    public function __construct(
        private Operacion $operacion,
        private AlertaDeLaEmpresa $alerta,
    ) {}

    public function cambiar(int $umbralBp): void
    {
        $this->operacion->enEmpresa(Capacidad::ConfiguracionEditar, function () use ($umbralBp): void {
            if ($umbralBp < 0 || $umbralBp > self::MAXIMO_BP) {
                throw Problema::de(CodigoDeError::DatosInvalidos, ['alerta_precio_bp' => 'Elige un porcentaje de 0% a 100%.']);
            }
            $anterior = $this->alerta->cambiar($umbralBp);
            Bitacora::registrar(AccionDeCosteo::ConfigurarAlertaDePrecio, 'empresa', Tenancy::actual(), [
                'antes_bp' => $anterior, 'despues_bp' => $umbralBp,
            ]);
        });
    }
}
