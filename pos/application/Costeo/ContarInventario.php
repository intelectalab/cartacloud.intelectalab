<?php

namespace Pos\Application\Costeo;

use Closure;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Costeo\ConteoFisico;
use Pos\Domain\Costeo\CosteoInvalido;
use Pos\Domain\Costeo\DiferenciaDeConteo;
use Pos\Domain\Costeo\Existencia;
use Pos\Domain\Costeo\MotivoDeCosteoInvalido;
use Pos\Domain\Costeo\TipoDeMovimientoDeStock;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Costeo\Almacen;
use Pos\Infrastructure\Costeo\Conteo;
use Pos\Infrastructure\Costeo\InsumosGuardados;
use Pos\Infrastructure\Costeo\Inventario;
use Pos\Infrastructure\Costeo\LineaDeConteo;
use Pos\Infrastructure\Costeo\Origen;

final readonly class ContarInventario
{
    private const string ABIERTO = 'contando';

    public function __construct(
        private Operacion $operacion,
        private InsumosGuardados $insumos,
        private Inventario $inventario,
    ) {}

    public function abrir(int $localId): int
    {
        return $this->operacion->enLocal(Capacidad::InventarioContar, $localId, function (int $por) use ($localId): int {
            $almacenId = $this->inventario->almacenDe($localId);
            Almacen::query()->lockForUpdate()->findOrFail($almacenId);
            if (Conteo::query()->where('almacen_id', $almacenId)->where('estado', self::ABIERTO)->exists()) {
                throw ErrorDeCosteo::ConteoEnCurso->problema();
            }
            $conteo = Conteo::query()->create(['almacen_id' => $almacenId, 'iniciado_por' => $por, 'estado' => self::ABIERTO]);
            Bitacora::registrar(AccionDeCosteo::AbrirConteo, 'inventario_fisico', $conteo->id, localId: $localId);

            return $conteo->id;
        });
    }

    /** @param  array<int, int>  $contadosMil */
    public function anotar(int $conteoId, array $contadosMil): void
    {
        $this->enConteo($conteoId, function (Conteo $conteo) use ($contadosMil): void {
            $this->exigirSinDeclarar($conteo);
            CosteoInvalido::si($contadosMil === [] || min($contadosMil) < 0, MotivoDeCosteoInvalido::CantidadInvalida);
            $this->insumos->activos(array_keys($contadosMil));
            LineaDeConteo::query()->upsert(array_map(fn (int $insumoId, int $contado): array => [
                'tenant_id' => Tenancy::actual(), 'inventario_id' => $conteo->id, 'insumo_id' => $insumoId, 'contado_mil' => $contado,
            ], array_keys($contadosMil), $contadosMil), ['tenant_id', 'inventario_id', 'insumo_id'], ['contado_mil']);
        });
    }

    public function declarar(int $conteoId): void
    {
        $this->enConteo($conteoId, function (Conteo $conteo, int $localId): void {
            $this->exigirSinDeclarar($conteo);
            $lineas = $this->lineas($conteo->id);
            if ($lineas->isEmpty()) {
                throw Problema::de(CodigoDeError::DatosInvalidos, ['contado' => 'Cuenta al menos un insumo.']);
            }
            $existencias = $this->existencias($conteo, $lineas);
            foreach ($lineas as $linea) {
                $this->linea($linea)->update(['teorico_mil' => $existencias[$linea->insumo_id]->cantidadMil]);
            }
            $conteo->update(['declarado_en' => DB::raw('now()')]);
            Bitacora::registrar(AccionDeCosteo::DeclararConteo, 'inventario_fisico', $conteo->id, localId: $localId);
        });
    }

    /** @param  array<int, string>  $causas */
    public function cerrar(int $conteoId, array $causas): void
    {
        $this->enConteo($conteoId, function (Conteo $conteo, int $localId) use ($causas): void {
            if ($conteo->declarado_en === null) {
                throw ErrorDeCosteo::ConteoSinDeclarar->problema();
            }
            $lineas = $this->lineas($conteo->id);
            $existencias = $this->existencias($conteo, $lineas);
            foreach ($lineas as $linea) {
                $ajuste = ConteoFisico::ajustar(
                    self::diferencia($linea, $existencias[$linea->insumo_id]),
                    $causas[$linea->insumo_id] ?? '',
                );
                if ($ajuste !== null) {
                    $this->linea($linea)->update(['causa_diferencia' => $ajuste->causa]);
                    $this->inventario->mover(
                        $localId,
                        $conteo->almacen_id,
                        $linea->insumo_id,
                        TipoDeMovimientoDeStock::AjusteDeConteo,
                        $ajuste->cantidadMil,
                        $ajuste->costoUnitMc,
                        new Origen('inventario_fisico', $conteo->id),
                    );
                }
            }
            $conteo->update(['estado' => 'cerrado', 'cerrado_en' => DB::raw('now()')]);
            Bitacora::registrar(AccionDeCosteo::CerrarConteo, 'inventario_fisico', $conteo->id, localId: $localId);
        });
    }

    /** @return list<LineaDelConteo> */
    public function ver(int $conteoId): array
    {
        [$conteo, $localId] = $this->buscar($conteoId);

        return $this->operacion->enLocal(Capacidad::InventarioContar, $localId, function () use ($conteo): array {
            $lineas = $this->lineas($conteo->id);
            $existencias = $conteo->declarado_en === null ? [] : $this->existencias($conteo, $lineas);

            return array_values($lineas->map(fn (LineaDeConteo $linea): LineaDelConteo => new LineaDelConteo(
                $linea->insumo_id,
                $linea->contado_mil,
                isset($existencias[$linea->insumo_id]) ? self::diferencia($linea, $existencias[$linea->insumo_id]) : null,
                $linea->causa_diferencia,
            ))->all());
        });
    }

    /** @param  Closure(Conteo, int): void  $accion */
    private function enConteo(int $conteoId, Closure $accion): void
    {
        [, $localId] = $this->buscar($conteoId);
        $this->operacion->enLocal(Capacidad::InventarioContar, $localId, function () use ($conteoId, $localId, $accion): void {
            $conteo = Conteo::query()->lockForUpdate()->findOrFail($conteoId);
            if ($conteo->estado !== self::ABIERTO) {
                throw ErrorDeCosteo::ConteoCerrado->problema();
            }
            $accion($conteo, $localId);
        });
    }

    /** @return array{Conteo, int} */
    private function buscar(int $conteoId): array
    {
        $conteo = Conteo::query()->findOrFail($conteoId);

        return [$conteo, Almacen::query()->findOrFail($conteo->almacen_id)->local_id];
    }

    private function exigirSinDeclarar(Conteo $conteo): void
    {
        if ($conteo->declarado_en !== null) {
            throw ErrorDeCosteo::ConteoDeclarado->problema();
        }
    }

    /** @return Collection<int, LineaDeConteo> */
    private function lineas(int $conteoId): Collection
    {
        return LineaDeConteo::query()->where('inventario_id', $conteoId)->orderBy('insumo_id')->get();
    }

    /** @return Builder<LineaDeConteo> */
    private function linea(LineaDeConteo $linea): Builder
    {
        return LineaDeConteo::query()->where('inventario_id', $linea->inventario_id)->where('insumo_id', $linea->insumo_id);
    }

    /**
     * @param  Collection<int, LineaDeConteo>  $lineas
     * @return array<int, Existencia>
     */
    private function existencias(Conteo $conteo, Collection $lineas): array
    {
        return $this->inventario->bloquear($conteo->almacen_id, array_values($lineas->map(fn (LineaDeConteo $linea): int => $linea->insumo_id)->all()));
    }

    private static function diferencia(LineaDeConteo $linea, Existencia $existencia): DiferenciaDeConteo
    {
        return ConteoFisico::comparar($linea->contado_mil, (int) $linea->teorico_mil, $existencia->costoPromedioMc);
    }
}
