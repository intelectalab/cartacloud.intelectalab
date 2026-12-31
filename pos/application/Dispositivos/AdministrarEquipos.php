<?php

namespace Pos\Application\Dispositivos;

use Closure;
use Core\Audit\Bitacora;
use Core\Auth\Acceso\Token;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Application\Carta\ErrorDeCarta;
use Pos\Domain\Comprobantes\SeriesAgotadas;
use Pos\Infrastructure\Configuracion\Caja;
use Pos\Infrastructure\Dispositivos\CodigoDeEnlace;
use Pos\Infrastructure\Dispositivos\Dispositivo;
use Pos\Infrastructure\Dispositivos\SeriesDeCaja;
use Pos\Infrastructure\Dispositivos\Traspaso;
use Pos\Infrastructure\Permisos\Local;
use SensitiveParameter;

final readonly class AdministrarEquipos
{
    public function __construct(private SeriesDeCaja $series) {}

    /** @return array{codigo_enlace: string, vence_en: string} */
    public function crearEnlace(int $cajaId): array
    {
        return $this->enCaja($cajaId, function (Caja $caja): array {
            if (! $caja->activa) {
                throw ErrorDeCarta::EstaArchivado->problema();
            }
            self::exigirLibre($caja->id);
            $this->anularCodigo($caja->id);
            $codigo = CodigoSecreto::nuevo();
            $vence = Carbon::now('UTC')->addMinutes(config()->integer('dispositivos.minutos_de_enlace'));
            CodigoDeEnlace::query()->create([
                'caja_id' => $caja->id, 'codigo_hash' => $codigo->resumen(), 'creado_por' => PersonaActual::exigir(), 'vence_en' => $vence->toIso8601String(),
            ]);
            Bitacora::registrar(AccionDeDispositivos::CrearEnlace, 'caja', $caja->id, localId: $caja->local_id);

            return ['codigo_enlace' => $codigo->texto(), 'vence_en' => $vence->toIso8601ZuluString()];
        });
    }

    public function registrar(#[SensitiveParameter] string $texto, string $nombre, ?string $version): EquipoRegistrado
    {
        $codigo = CodigoSecreto::leer($texto) ?? throw ErrorDeDispositivos::CodigoVencido->problema();
        Tenancy::fijar($codigo->empresaId);
        $encontrado = self::vigentes()->where('codigo_hash', $codigo->resumen())->first() ?? throw ErrorDeDispositivos::CodigoVencido->problema();
        $cajaId = $encontrado->caja_id;
        if ($cajaId === null) {
            return DB::transaction(fn (): EquipoRegistrado => AdministrarEquiposDelSalon::registrar(
                self::vigentes()->whereKey($encontrado->id)->lockForUpdate()->first() ?? throw ErrorDeDispositivos::CodigoVencido->problema(), $nombre, $version,
            ));
        }

        return $this->enCaja($cajaId, function (Caja $caja) use ($codigo, $nombre, $version): EquipoRegistrado {
            $enlace = self::vigentes()->where('codigo_hash', $codigo->resumen())->lockForUpdate()->first() ?? throw ErrorDeDispositivos::CodigoVencido->problema();
            self::exigirLibre($caja->id);
            PersonaActual::fijar($enlace->creado_por);

            $id = (string) Str::uuid();
            $token = TokenDeDispositivo::nuevo($id);
            $dispositivo = Dispositivo::query()->create([
                'id' => $id, 'local_id' => $caja->local_id, 'caja_id' => $caja->id, 'nombre' => trim($nombre), 'version_app' => $version,
                'modo' => Local::query()->whereKey($caja->local_id)->value('modo_mostrador') === true ? 'mostrador' : 'caja',
                'token_hash' => Token::resumen($token), 'registrado_por' => $enlace->creado_por,
            ]);
            $enlace->update(['usado_en' => DB::raw('now()'), 'dispositivo_id' => $id]);
            if ($this->series->activas($caja->id)->isEmpty()) {
                $this->series->asignar($caja->id);
            }
            Traspaso::query()->where('caja_id', $caja->id)->whereNull('dispositivo_entrante')->update(['dispositivo_entrante' => $id]);
            Bitacora::registrar(AccionDeDispositivos::Registrar, 'dispositivo', $id, ['nombre' => $dispositivo->nombre, 'caja_id' => $caja->id], $caja->local_id);

            return new EquipoRegistrado($dispositivo, $token);
        });
    }

    /** @param  array<string, int>  $correlativos */
    public function liberar(Dispositivo $dispositivo, int $colaPendiente, array $correlativos): void
    {
        $this->enCaja($dispositivo->caja_id ?? throw ErrorDeDispositivos::CajaSinEquipo->problema(), function (Caja $caja) use ($dispositivo, $colaPendiente, $correlativos): void {
            $recibidos = $this->series->activas($caja->id)->pluck('ultimo_correlativo_recibido', 'serie')->all();
            ksort($recibidos);
            ksort($correlativos);
            if ($colaPendiente > 0 || $recibidos !== $correlativos) {
                throw ErrorDeDispositivos::ColaPendiente->problema();
            }
            if (DB::table('turno_caja')->where('tenant_id', Tenancy::actual())->where('caja_id', $caja->id)->where('estado', '<>', 'cerrado')->exists()) {
                throw ErrorDeDispositivos::TurnoAbierto->problema();
            }
            $this->revocar($caja, $dispositivo, 'ordenado', 'Entregó la caja');
            Bitacora::registrar(AccionDeDispositivos::Liberar, 'dispositivo', $dispositivo->id, ['nombre' => $dispositivo->nombre, 'caja_id' => $caja->id], $caja->local_id);
        });
    }

    /** @return array{series_congeladas: list<string>, series_nuevas: list<string>} */
    public function forzar(int $cajaId, string $motivo): array
    {
        return $this->enCaja($cajaId, function (Caja $caja) use ($motivo): array {
            $dispositivo = self::activoEn($caja->id) ?? throw ErrorDeDispositivos::CajaSinEquipo->problema();
            $this->revocar($caja, $dispositivo, 'forzado', $motivo);
            $pudoVender = $dispositivo->ultimo_contacto !== null;
            $congeladas = $pudoVender ? $this->series->congelar($caja->id, $motivo) : [];
            $nuevas = $pudoVender ? $this->series->asignar($caja->id) : [];
            Bitacora::registrar(AccionDeDispositivos::Revocar, 'dispositivo', $dispositivo->id, [
                'nombre' => $dispositivo->nombre, 'caja_id' => $caja->id, 'motivo' => $motivo, 'congeladas' => $congeladas, 'nuevas' => $nuevas,
            ], $caja->local_id);

            return ['series_congeladas' => $congeladas, 'series_nuevas' => $nuevas];
        });
    }

    private function revocar(Caja $caja, Dispositivo $dispositivo, string $clase, string $motivo): void
    {
        $revocados = Dispositivo::query()->whereKey($dispositivo->id)->whereNull('revocado_en')
            ->update(['revocado_en' => Carbon::now('UTC')->format('Y-m-d H:i:s.uP'), 'revocado_motivo' => $motivo]);
        if ($revocados === 0) {
            throw ErrorDeDispositivos::DispositivoRevocado->problema();
        }
        $this->anularCodigo($caja->id);
        Traspaso::query()->create([
            'id' => (string) Str::uuid(), 'caja_id' => $caja->id, 'dispositivo_saliente' => $dispositivo->id, 'clase' => $clase,
            'motivo' => $motivo, 'autorizado_por' => PersonaActual::exigir(),
        ]);
    }

    /**
     * @template T
     *
     * @param  Closure(Caja): T  $accion
     * @return T
     */
    private function enCaja(int $cajaId, Closure $accion): mixed
    {
        try {
            return DB::transaction(fn (): mixed => $accion(Caja::query()->lockForUpdate()->findOrFail($cajaId)));
        } catch (SeriesAgotadas) {
            throw ErrorDeDispositivos::SeriesAgotadas->problema();
        }
    }

    private function anularCodigo(int $cajaId): void
    {
        CodigoDeEnlace::query()->where('caja_id', $cajaId)->whereNull('usado_en')->whereNull('anulado_en')->update(['anulado_en' => DB::raw('now()')]);
    }

    private static function exigirLibre(int $cajaId): void
    {
        if (self::activoEn($cajaId) !== null) {
            throw ErrorDeDispositivos::CajaConEquipo->problema();
        }
    }

    private static function activoEn(int $cajaId): ?Dispositivo
    {
        return Dispositivo::query()->where('caja_id', $cajaId)->whereNull('revocado_en')->first();
    }

    /** @return Builder<CodigoDeEnlace> */
    private static function vigentes(): Builder
    {
        return CodigoDeEnlace::query()->whereNull('usado_en')->whereNull('anulado_en')->whereRaw('vence_en > now()');
    }
}
