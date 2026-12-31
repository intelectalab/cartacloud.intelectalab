<?php

namespace Pos\Application\Cadena;

use Core\Audit\Bitacora;
use Illuminate\Support\Facades\DB;
use Pos\Application\Costeo\AsentarProduccion;
use Pos\Application\Costeo\Operacion;
use Pos\Domain\Cadena\RendimientoDeLote;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Cadena\Lote;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Permisos\Local;

final readonly class ProducirLote
{
    public function __construct(private Operacion $operacion, private AsentarProduccion $asentar) {}

    public function registrar(int $centralId, int $insumoId, int $tandasMil, int $producidoMil): Lote
    {
        return $this->operacion->enEmpresa(Capacidad::CocinaCentralGestionar, function (int $por) use ($centralId, $insumoId, $tandasMil, $producidoMil): Lote {
            self::exigirCentral($centralId);
            $produccion = $this->asentar->enLocal($centralId, $insumoId, $tandasMil, $producidoMil);
            $rendimiento = RendimientoDeLote::deTandas($produccion->rendimientoMil, $tandasMil, $producidoMil);
            $lote = Lote::query()->create([
                'local_id' => $centralId, 'insumo_id' => $insumoId, 'receta_version_id' => $produccion->versionId,
                'teorico_mil' => $rendimiento->teoricoMil, 'producido_mil' => $producidoMil, 'costo_total_cent' => $produccion->costoTotalCent,
                'costo_unit_mc' => $produccion->costoUnitMc, 'producido_en' => DB::raw('now()'), 'codigo_lote' => self::codigo($centralId),
                'produccion_id' => $produccion->id, 'registrado_por' => $por,
            ]);
            Bitacora::registrar(AccionDeCadena::RegistrarLote, 'lote', $lote->id, [
                'codigo' => $lote->codigo_lote, 'insumo_id' => $insumoId, 'tandas_mil' => $tandasMil, 'producido_mil' => $producidoMil, 'merma_bp' => $rendimiento->mermaBp,
            ], $centralId);

            return $lote->refresh();
        });
    }

    public static function exigirCentral(int $localId): void
    {
        if (Local::query()->whereKey($localId)->where('tipo', 'cocina_central')->where('activo', true)->doesntExist()) {
            throw ErrorDeCadena::NoEsCocinaCentral->problema();
        }
    }

    private static function codigo(int $centralId): string
    {
        Empresa::query()->whereKey(Empresa::actual()->id)->lockForUpdate()->first();
        $dia = 'L'.str_replace('-', '', substr(Calendario::diaOperativo($centralId), 2)).'-';
        $usados = Lote::query()->where('codigo_lote', 'like', "$dia%")->count();

        return $dia.str_pad((string) ($usados + 1), 2, '0', STR_PAD_LEFT);
    }
}
