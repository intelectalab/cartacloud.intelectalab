<?php

namespace Pos\Application\Personal;

use Core\Audit\Bitacora;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Personal\HorasTrabajadas;
use Pos\Domain\Personal\LineaDeReparto;
use Pos\Domain\Personal\MotivoDePersonal;
use Pos\Domain\Personal\Participante;
use Pos\Domain\Personal\PersonalInvalido;
use Pos\Domain\Personal\ReglaDeReparto;
use Pos\Domain\Personal\Reparto;
use Pos\Domain\Personal\RepartoDelRecargo;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Permisos\Persona;
use Pos\Infrastructure\Personal\LineaDeLiquidacion;
use Pos\Infrastructure\Personal\Liquidacion;
use Pos\Infrastructure\Personal\MarcasDelPeriodo;
use Pos\Infrastructure\Personal\PersonalDelLocal;
use Pos\Infrastructure\Personal\TipoDeLiquidacion;

final class Liquidar
{
    /** @param  array<string, int>  $factores */
    public static function calcular(TipoDeLiquidacion $tipo, int $localId, string $desde, string $hasta, ReglaDeReparto $regla, array $factores): RepartoCalculado
    {
        $local = Local::query()->findOrFail($localId);
        $pozo = PersonalDelLocal::pozoCent($tipo, $localId, $desde, $hasta);
        $marcas = MarcasDelPeriodo::de($local, $desde, $hasta);
        $impedimentos = array_keys(array_filter([
            ErrorDePersonal::PeriodoAbierto->value => $hasta >= Calendario::diaOperativo($localId),
            ErrorDePersonal::YaLiquidado->value => Liquidacion::query()->where('local_id', $localId)->where('tipo', $tipo)
                ->where('desde', '<=', $hasta)->where('hasta', '>=', $desde)->exists(),
            ErrorDePersonal::TurnosAbiertos->value => PersonalDelLocal::hayTurnosAbiertos($localId, $desde, $hasta),
            ErrorDePersonal::MarcasSinPareja->value => $marcas->sinPareja !== [],
            ErrorDePersonal::PozoVacio->value => $pozo === 0,
        ]));
        $segundos = array_column($marcas->horas, 'segundos', 'personaId');
        $equipo = $tipo === TipoDeLiquidacion::Recargo
            ? PersonalDelLocal::enElPeriodo($local, $desde, $hasta, $marcas->horas)
            : array_keys(array_filter($segundos));
        $personas = Persona::query()->orderBy('nombre')->orderBy('id')->findMany($equipo)->keyBy('id');
        $participantes = array_values($personas->map(fn (Persona $persona): Participante => new Participante(
            $persona->id,
            HorasTrabajadas::enMilesimos($segundos[$persona->id] ?? 0),
            $factores[$persona->puesto ?? ''] ?? Participante::FACTOR_NEUTRO_BP,
        ))->all());
        try {
            $lineas = $tipo === TipoDeLiquidacion::Recargo
                ? RepartoDelRecargo::calcular($pozo, $equipo, $participantes, $regla)
                : Reparto::calcular($pozo, $regla, $participantes);
        } catch (PersonalInvalido $error) {
            if (! in_array($error->motivo, [MotivoDePersonal::SinParticipantes, MotivoDePersonal::SinBaseDeReparto], true)) {
                throw $error;
            }
            $impedimentos[] = ErrorDePersonal::SinHoras->value;
            $lineas = [];
        }

        return new RepartoCalculado($pozo, array_map(ErrorDePersonal::from(...), $impedimentos), array_map(fn (LineaDeReparto $linea): array => [
            'usuario_id' => $linea->personaId,
            'nombre' => $personas->get($linea->personaId)->nombre ?? '',
            'puesto' => $personas->get($linea->personaId)?->puesto,
            'horas_mil' => $linea->horasMil,
            'factor_bp' => $linea->factorBp,
            'monto_cent' => $linea->montoCent,
        ], $lineas));
    }

    /** @param  array<string, int>  $factores */
    public static function cerrar(TipoDeLiquidacion $tipo, int $localId, string $desde, string $hasta, ReglaDeReparto $regla, array $factores, string $revision): Liquidacion
    {
        return DB::transaction(function () use ($tipo, $localId, $desde, $hasta, $regla, $factores, $revision): Liquidacion {
            Local::query()->lockForUpdate()->findOrFail($localId);
            $reparto = self::calcular($tipo, $localId, $desde, $hasta, $regla, $factores);
            if ($reparto->impedimentos !== []) {
                throw $reparto->impedimentos[0]->problema();
            }
            if ($reparto->revision !== $revision) {
                throw ErrorDePersonal::RepartoCambio->problema();
            }
            $liquidacion = Liquidacion::query()->create([
                'local_id' => $localId, 'tipo' => $tipo, 'desde' => $desde, 'hasta' => $hasta, 'pozo_cent' => $reparto->pozoCent, 'regla' => $regla,
                'factores' => $regla === ReglaDeReparto::HorasPonderadas ? $factores : null,
                'estado' => 'cerrada', 'cerrada_por' => PersonaActual::exigir(), 'cerrada_en' => DB::raw('now()'),
            ]);
            LineaDeLiquidacion::query()->insert(array_map(
                fn (array $linea): array => ['tenant_id' => Tenancy::actual(), 'liquidacion_id' => $liquidacion->id, ...$linea],
                $reparto->lineas,
            ));
            Bitacora::registrar(AccionDePersonal::Liquidar, 'liquidacion', $liquidacion->id, [
                'tipo' => $tipo->value, 'desde' => $desde, 'hasta' => $hasta, 'pozo_cent' => $reparto->pozoCent, 'regla' => $regla->value,
            ], $localId);

            return $liquidacion;
        });
    }
}
