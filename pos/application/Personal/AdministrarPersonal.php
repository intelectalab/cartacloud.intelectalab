<?php

namespace Pos\Application\Personal;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Core\Auth\PersonaActual;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Personal\PersonalInvalido;
use Pos\Domain\Personal\TipoDeMarcacion;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Pos\Infrastructure\Personal\CostoPorHora;
use Pos\Infrastructure\Personal\MarcacionGuardada;
use Pos\Infrastructure\Personal\PersonalDelLocal;
use Pos\Infrastructure\Personal\TurnoPersonal;

final readonly class AdministrarPersonal
{
    public function __construct(private AsignacionesGuardadas $asignaciones) {}

    public function ponerCosto(int $personaId, int $costoCent): void
    {
        DB::transaction(function () use ($personaId, $costoCent): void {
            $persona = $this->asignaciones->bloquearPersona($personaId);
            $permisos = $this->asignaciones->permisosDe(PersonaActual::exigir());
            $lugares = $this->asignaciones->vigentesDe($personaId)->pluck('local_id')->all();
            foreach ($lugares === [] ? [null] : $lugares as $localId) {
                if (! $permisos->tiene(Capacidad::PersonalProgramar, $localId)) {
                    throw Problema::de(CodigoDeError::SinCapacidad);
                }
            }
            if ($persona->getAttribute('costo_hora_cent') === $costoCent) {
                return;
            }
            $persona->update(['costo_hora_cent' => $costoCent]);
            CostoPorHora::query()->create(['usuario_id' => $personaId, 'costo_hora_cent' => $costoCent, 'registrado_por' => PersonaActual::exigir()]);
            Bitacora::registrar(AccionDePersonal::PonerCosto, 'usuario', $personaId);
        });
    }

    /** @param  array{local_id: int, usuario_id: int, fecha: string, inicio: string, fin: string, puesto?: string|null}  $datos */
    public function programar(array $datos): TurnoPersonal
    {
        return DB::transaction(function () use ($datos): TurnoPersonal {
            self::exigirDelLocal(PersonalDelLocal::trabajaAhora($datos['usuario_id'], $datos['local_id']));
            $persona = $this->asignaciones->bloquearPersona($datos['usuario_id']);
            $costo = $persona->getAttribute('costo_hora_cent');
            if (! is_int($costo)) {
                throw ErrorDePersonal::SinCosto->problema();
            }
            $turno = new TurnoPersonal([...$datos, 'puesto' => $datos['puesto'] ?? $persona->puesto, 'costo_hora_cent' => $costo]);
            self::exigirHorarioLibre($turno);
            $turno->save();
            Bitacora::registrar(AccionDePersonal::ProgramarTurno, 'turno_personal', $turno->id, $turno->only(['usuario_id', 'fecha', 'inicio', 'fin']), $turno->local_id);

            return $turno->refresh();
        });
    }

    /** @param  array<string, string|null>  $datos */
    public function cambiarTurno(int $id, array $datos): TurnoPersonal
    {
        return DB::transaction(function () use ($id, $datos): TurnoPersonal {
            $turno = $this->bloquearTurno($id);
            $this->asignaciones->bloquearPersona($turno->usuario_id);
            $turno->fill($datos);
            $cambios = $turno->getDirty();
            if ($cambios !== []) {
                self::exigirHorarioLibre($turno);
                $antes = array_intersect_key($turno->getRawOriginal(), $cambios);
                $turno->save();
                Bitacora::registrar(AccionDePersonal::CambiarTurno, 'turno_personal', $id, ['antes' => $antes, 'despues' => $cambios], $turno->local_id);
            }

            return $turno->refresh();
        });
    }

    public function anularTurno(int $id, string $motivo): void
    {
        DB::transaction(function () use ($id, $motivo): void {
            $turno = $this->bloquearTurno($id);
            $turno->update(['anulado_en' => DB::raw('now()'), 'anulado_por' => PersonaActual::exigir(), 'anulado_motivo' => $motivo]);
            Bitacora::registrar(AccionDePersonal::AnularTurno, 'turno_personal', $id, ['motivo' => $motivo], $turno->local_id);
        });
    }

    public function registrarMarca(int $localId, int $personaId, TipoDeMarcacion $tipo, DateTimeImmutable $momento, string $motivo): MarcacionGuardada
    {
        return DB::transaction(function () use ($localId, $personaId, $tipo, $momento, $motivo): MarcacionGuardada {
            self::exigirDelLocal(PersonalDelLocal::trabajoAlgunaVez($personaId, $localId));
            $marca = self::crearMarca($localId, $personaId, $tipo, $momento, $motivo);
            Bitacora::registrar(AccionDePersonal::RegistrarMarca, 'marcacion', $marca->id, [
                'usuario_id' => $personaId, 'tipo' => $tipo->value, 'ocurrido_en' => $momento->format(DATE_ATOM), 'motivo' => $motivo,
            ], $localId);

            return $marca;
        });
    }

    public function corregirMarca(string $id, DateTimeImmutable $momento, string $motivo): MarcacionGuardada
    {
        return DB::transaction(function () use ($id, $momento, $motivo): MarcacionGuardada {
            $marca = $this->retirarMarca($id, $motivo);
            $nueva = self::crearMarca($marca->local_id, $marca->usuario_id, $marca->tipo, $momento, $motivo, $id);
            Bitacora::registrar(AccionDePersonal::CorregirMarca, 'marcacion', $id, [
                'antes' => $marca->ocurrido_en->format(DATE_ATOM), 'despues' => $momento->format(DATE_ATOM), 'motivo' => $motivo,
            ], $marca->local_id);

            return $nueva;
        });
    }

    public function anularMarca(string $id, string $motivo): void
    {
        DB::transaction(function () use ($id, $motivo): void {
            $marca = $this->retirarMarca($id, $motivo);
            Bitacora::registrar(AccionDePersonal::AnularMarca, 'marcacion', $id, ['motivo' => $motivo], $marca->local_id);
        });
    }

    private function retirarMarca(string $id, string $motivo): MarcacionGuardada
    {
        $marca = MarcacionGuardada::query()->whereNull('anulada_en')->lockForUpdate()->findOrFail($id);
        $marca->update(['anulada_en' => DB::raw('now()'), 'anulada_por' => PersonaActual::exigir(), 'anulada_motivo' => $motivo]);

        return $marca;
    }

    private static function crearMarca(int $localId, int $personaId, TipoDeMarcacion $tipo, DateTimeImmutable $momento, string $motivo, ?string $corrige = null): MarcacionGuardada
    {
        if ($momento > new DateTimeImmutable) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['ocurrido_en' => 'Elige una hora que ya pasó.']);
        }

        return MarcacionGuardada::query()->create([
            'local_id' => $localId, 'usuario_id' => $personaId, 'tipo' => $tipo, 'ocurrido_en' => $momento,
            'registrada_por' => PersonaActual::exigir(), 'motivo' => $motivo, 'corrige_id' => $corrige,
        ]);
    }

    private function bloquearTurno(int $id): TurnoPersonal
    {
        return TurnoPersonal::query()->whereNull('anulado_en')->lockForUpdate()->findOrFail($id);
    }

    private static function exigirDelLocal(bool $trabaja): void
    {
        if (! $trabaja) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['usuario_id' => 'Elige a alguien que trabaje en este local.']);
        }
    }

    private static function exigirHorarioLibre(TurnoPersonal $turno): void
    {
        try {
            $turno->programado();
        } catch (PersonalInvalido) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['fin' => 'La salida debe ser distinta de la entrada.']);
        }
        $lapso = 'tsrange(%1$s::date + %2$s::time, %1$s::date + %3$s::time + case when %3$s::time <= %2$s::time then interval \'1 day\' else interval \'0\' end)';
        $cruzado = TurnoPersonal::query()->where('usuario_id', $turno->usuario_id)->whereNull('anulado_en')
            ->when($turno->exists, fn ($otros) => $otros->whereKeyNot($turno->id))
            ->whereRaw(
                sprintf($lapso, 'fecha', 'inicio', 'fin').' && '.sprintf($lapso, '?', '?', '?'),
                [$turno->fecha, $turno->inicio, $turno->fecha, $turno->fin, $turno->fin, $turno->inicio],
            )->exists();
        if ($cruzado) {
            throw ErrorDePersonal::TurnoCruzado->problema();
        }
    }
}
